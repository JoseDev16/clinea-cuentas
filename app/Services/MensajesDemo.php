<?php

namespace App\Services;

use App\Models\SolicitudDemo;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Los WhatsApp automáticos de quien pide la demo. Salen por el canal de
 * FSTUDIOS Agentes, así las respuestas le llegan a Sofía:
 *
 *  1. Inicial: al pedirla, «su acceso ya está activo, se lo mandamos al correo».
 *  2. Control, a las 3 horas (de noche, a las 8 a. m. siguientes): si no entró,
 *     le pregunta si tuvo algún problema; si ya entró, qué le pareció.
 *
 * Cada uno sale una sola vez por teléfono. El control no sale si la persona ya
 * está conversando. Corre cada minuto (cuentas:mensajes-demo).
 */
class MensajesDemo
{
    /** Pasado este rato ya no tiene sentido el mensaje inicial (p. ej. si se enciende hoy). */
    private const MINUTOS_INICIAL = 60;

    /** Un control que no pudo salir en este tiempo ya no se manda. */
    private const HORAS_CONTROL = 12;

    private const MAX_INTENTOS = 3;

    /** No se repite a un mismo teléfono que vuelve a pedir la demo. */
    private const DIAS_SIN_REPETIR = 7;

    public function __construct(private InstanciaDemo $instancia) {}

    /** @return int cuántos mensajes salieron */
    public function revisar(): int
    {
        $c = config('clinea.demo.mensajes');
        if (blank($c['url']) || blank($c['token'])) {
            return 0;
        }

        return ($c['inicial'] ? $this->iniciales() : 0) + ($c['control'] ? $this->controles() : 0);
    }

    private function deLasDemosActivas(): Builder
    {
        return SolicitudDemo::query()->where('estado', 'enviada')->whereIn('instancia', config('clinea.demo.mensajes.instancias'));
    }

    private function iniciales(): int
    {
        $enviados = 0;
        $pendientes = $this->deLasDemosActivas()->whereNull('mensaje_inicial')
            ->where('created_at', '>=', now()->subMinutes(self::MINUTOS_INICIAL))->oldest('id')->get();

        foreach ($pendientes as $s) {
            $plantilla = config('clinea.demo.mensajes.plantillas.inicial.'.($s->instancia ?? 'sv'));
            $enviados += match (true) {
                ! $plantilla => $this->marcar($s, 'inicial', 'sin_plantilla'),
                $this->telefono($s) === null => $this->marcar($s, 'inicial', 'sin_telefono'),
                $this->yaSeLeMando($s, 'inicial') => $this->marcar($s, 'inicial', 'repetido'),
                default => $this->enviar($s, 'inicial', 'enviado', $plantilla),
            };
        }

        return $enviados;
    }

    private function controles(): int
    {
        if (! self::horaHabil(now())) {
            return 0;
        }

        $enviados = 0;
        // Solo quien pasó por el inicial: al encenderlo no le cae a los que pidieron la demo antes.
        $pendientes = $this->deLasDemosActivas()->whereNotNull('mensaje_inicial')->whereNull('mensaje_control')
            ->where('created_at', '>=', now()->subDays(2))->oldest('id')->get()
            ->filter(fn (SolicitudDemo $s) => self::horaDeControl($s->created_at)->between(now()->subHours(self::HORAS_CONTROL), now()));

        foreach ($pendientes as $s) {
            if ($this->telefono($s) === null) {
                $this->marcar($s, 'control', 'sin_telefono');
            } elseif ($this->yaSeLeMando($s, 'control') || $this->pidioOtraDespues($s)) {
                $this->marcar($s, 'control', 'repetido');
            } else {
                $enviados += $this->controlar($s);
            }
        }

        return $enviados;
    }

    /** Pregunta a la demo EN ESTE MOMENTO si entró: lo guardado puede tener 10 minutos. */
    private function controlar(SolicitudDemo $s): int
    {
        try {
            $d = $this->instancia->actividad([$s->email], 10, $s->instancia ?? 'sv')[mb_strtolower($s->email)] ?? null;
        } catch (Throwable $e) {
            // Sin saber si entró no se manda nada: se vuelve a preguntar en un minuto.
            Log::warning("No se pudo ver si entró a su demo la solicitud {$s->id}", ['error' => $e->getMessage()]);

            return 0;
        }
        if ($d === null) {
            return $this->marcar($s, 'control', 'sin_demo');
        }

        $entro = ! empty($d['primer_ingreso_en']);

        return $this->enviar($s, 'control', $entro ? 'opinion' : 'no_entro',
            config('clinea.demo.mensajes.plantillas.'.($entro ? 'opinion' : 'no_entro')));
    }

    private function enviar(SolicitudDemo $s, string $cual, string $resultado, array $plantilla): int
    {
        $variables = array_slice([
            mb_substr(trim(preg_replace('/\s+/u', ' ', $s->nombre)), 0, 60),
            $s->demo_expira_at->copy()->timezone(config('app.timezone'))->locale('es')->isoFormat('dddd D [de] MMMM'),
        ], 0, $plantilla['variables']);

        try {
            $r = Http::withToken(config('clinea.demo.mensajes.token'))->acceptJson()->timeout(25)
                ->post(config('clinea.demo.mensajes.url'), [
                    'telefono' => $this->telefono($s),
                    'nombre' => $s->nombre,
                    'plantilla' => $plantilla['sid'],
                    'variables' => $variables,
                    'texto' => str_replace(['{{1}}', '{{2}}'], array_pad($variables, 2, ''), $plantilla['texto']),
                    // Con la misma referencia Agentes no lo manda dos veces, aunque aquí no llegue su respuesta.
                    'referencia' => "demo:{$s->id}:{$cual}",
                    'origen' => 'clinea-cuentas',
                ] + ($cual === 'control' ? ['solo_si_callado_desde' => $s->created_at->toIso8601String()] : []));
            if (! $r->successful() || ! $r->json('ok')) {
                throw new RuntimeException('Agentes respondió '.$r->status().': '.mb_substr((string) ($r->json('error') ?? $r->json('message')), 0, 200));
            }
        } catch (Throwable $e) {
            $s->increment('mensaje_intentos');
            Log::error("No salió el WhatsApp «{$cual}» de la demo {$s->id} (intento {$s->mensaje_intentos})", ['error' => $e->getMessage()]);

            return $s->mensaje_intentos >= self::MAX_INTENTOS ? $this->marcar($s, $cual, 'fallo') : 0;
        }

        $omitido = (bool) $r->json('omitido');
        $this->marcar($s, $cual, $omitido ? 'conversando' : $resultado);

        return $omitido ? 0 : 1;
    }

    private function marcar(SolicitudDemo $s, string $cual, string $resultado): int
    {
        $s->update(["mensaje_{$cual}" => $resultado, "mensaje_{$cual}_at" => now(), 'mensaje_intentos' => 0]);

        return 0;
    }

    private function yaSeLeMando(SolicitudDemo $s, string $cual): bool
    {
        return $this->otrasDelMismo($s)
            ->contains(fn (SolicitudDemo $o) => in_array($o->{"mensaje_{$cual}"}, ['enviado', 'no_entro', 'opinion', 'conversando'], true));
    }

    /** Pidió otra después: el control le toca a la más nueva, que es la que usará. */
    private function pidioOtraDespues(SolicitudDemo $s): bool
    {
        return $this->otrasDelMismo($s)->contains(fn (SolicitudDemo $o) => $o->id > $s->id);
    }

    private function otrasDelMismo(SolicitudDemo $s)
    {
        return SolicitudDemo::query()->where('estado', 'enviada')->whereKeyNot($s->id)->whereNotNull('whatsapp')
            ->where('created_at', '>=', now()->subDays(self::DIAS_SIN_REPETIR))->get()
            ->filter(fn (SolicitudDemo $o) => $this->telefono($o) === $this->telefono($s));
    }

    /** 3 horas después de pedirla; si cae de noche, a las 8 a. m. siguientes. */
    public static function horaDeControl(CarbonInterface $pedida): Carbon
    {
        $c = config('clinea.demo.mensajes');
        $hora = Carbon::parse($pedida)->timezone(config('app.timezone'))->addHours($c['horas_control']);
        if (self::horaHabil($hora)) {
            return $hora;
        }

        return ($hora->hour >= $c['hasta'] ? $hora->addDay() : $hora)->setTime($c['desde'], 0);
    }

    private static function horaHabil(CarbonInterface $hora): bool
    {
        $h = Carbon::parse($hora)->timezone(config('app.timezone'))->hour;

        return $h >= config('clinea.demo.mensajes.desde') && $h < config('clinea.demo.mensajes.hasta');
    }

    /**
     * Con código de país. Muchos escriben solo sus 8 dígitos, que existen en
     * los tres países: se completa con el suyo para no escribirle a otra persona.
     */
    private function telefono(SolicitudDemo $s): ?string
    {
        $d = ltrim(preg_replace('/\D+/', '', (string) $s->whatsapp), '0');
        if (strlen($d) === 8) {
            $pais = in_array($s->pais, ['SV', 'HN', 'GT'], true) ? $s->pais : match (true) {
                str_ends_with((string) $s->instancia, 'hn') => 'HN',
                str_ends_with((string) $s->instancia, 'gt') => 'GT',
                default => 'SV',
            };
            $d = ['SV' => '503', 'HN' => '504', 'GT' => '502'][$pais].$d;
        }

        return strlen($d) >= 10 && strlen($d) <= 15 ? '+'.$d : null;
    }
}
