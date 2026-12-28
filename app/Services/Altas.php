<?php

namespace App\Services;

use App\Mail\AccesosClinica;
use App\Models\Alta;
use App\Models\Suscripcion;
use App\Support\FormularioPublico;
use App\Support\PasosAlta;
use App\Support\Recetas;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * El camino de una clínica nueva: enlace → el doctor llena → José aprueba →
 * el servidor la levanta → llegan los accesos.
 *
 * La web nunca crea nada en el servidor: solo deja el alta «aprobada». Un
 * proceso de root (atender-altas.sh, en el EMR) pregunta cada minuto por la
 * siguiente, corre el script y devuelve el resultado.
 */
class Altas
{
    public function __construct(private Avisos $avisos) {}

    public function crear(array $datos = [], bool $conWhatsapp = false, ?string $para = null, ?Suscripcion $s = null): Alta
    {
        $alta = new Alta([
            'suscripcion_id' => $s?->id,
            'para' => $para,
            'con_whatsapp' => $conWhatsapp,
            'datos' => $datos + PasosAlta::iniciales(),
            'estado' => 'abierta',
        ]);
        $this->renovarEnlace($alta);

        return $alta;
    }

    /** La de esta suscripción; si no tiene (o se anuló), se crea con lo que ya se sabe del cliente. */
    public function paraSuscripcion(Suscripcion $s): Alta
    {
        if ($alta = $s->alta()->first()) {
            return $alta;
        }

        return $this->crear([
            'pais' => $s->pais,
            'clinica' => $s->clinica,
            ...self::separarTratamiento($s->nombre_contacto),
            'correo' => mb_strtolower($s->email),
        ], conWhatsapp: $s->plan === 'whatsapp', para: $s->clinica, s: $s);
    }

    /** Clave nueva y 30 días más: el enlace anterior deja de servir. */
    public function renovarEnlace(Alta $alta): void
    {
        $token = Str::random(40);
        $alta->fill([
            'token' => $token,
            'token_hash' => hash('sha256', $token),
            'vence_at' => now()->addDays(config('clinea.altas.dias_enlace')),
        ])->save();
    }

    /** El doctor terminó y lo mandó a revisar. */
    public function enviar(Alta $alta): void
    {
        $primera = $alta->estado === 'abierta';
        $alta->update([
            'estado' => 'enviada',
            'enviada_at' => $alta->enviada_at ?? now(),
            'subdominio' => $alta->subdominio ?? $this->sugerirSubdominio($alta),
        ]);

        if ($primera) {
            $this->avisos->alta($alta, 'enviada');
        }
    }

    /** @throws RuntimeException si algo impide crearla, en palabras de José */
    public function aprobar(Alta $alta, string $subdominio, bool $conWhatsapp): void
    {
        if (! in_array($alta->estado, ['enviada', 'error'], true)) {
            throw new RuntimeException('Esta clínica ya no está por revisar.');
        }
        if ($faltan = $alta->pasosPendientes()) {
            throw new RuntimeException('Faltan datos en: '.implode(', ', array_map(fn ($p) => PasosAlta::PASOS[$p], $faltan)).'.');
        }

        // Si se detuvo a medias, el servidor retoma la misma carpeta y la misma
        // base: el nombre ya no se puede cambiar.
        if ($alta->creando_at) {
            $subdominio = $alta->subdominio;
        } elseif ($problema = $this->problemaSubdominio($subdominio, $alta)) {
            throw new RuntimeException($problema);
        }

        $alta->update([
            'estado' => 'aprobada', 'subdominio' => $subdominio, 'con_whatsapp' => $conWhatsapp,
            'aprobada_at' => now(), 'detalle' => null,
        ]);
    }

    public function problemaSubdominio(string $sub, ?Alta $alta = null): ?string
    {
        return match (true) {
            ! preg_match('/^[a-z][a-z0-9-]{1,38}[a-z0-9]$/', $sub) => 'El subdominio lleva solo minúsculas, números y guiones, y empieza con letra (de 3 a 40 caracteres).',
            in_array($sub, config('clinea.altas.subdominios_reservados'), true) => "«{$sub}» está reservado.",
            Alta::where('subdominio', $sub)->when($alta, fn ($q) => $q->whereKeyNot($alta->id))->exists(),
            is_dir(config('clinea.altas.carpeta_instancias')."/{$sub}.".config('clinea.altas.dominio')) => "«{$sub}» ya lo usa otra clínica.",
            default => null,
        };
    }

    /** «Clínica Médica Genesis» → clinicamedicagenesis; si está ocupado, con el país o un número. */
    public function sugerirSubdominio(Alta $alta): ?string
    {
        $base = substr((string) preg_replace('/[^a-z0-9]/', '', Str::lower(Str::ascii((string) $alta->dato('clinica')))), 0, 30);
        $base = ltrim($base, '0123456789');
        if (strlen($base) < 3) {
            return null;
        }
        foreach (['', strtolower((string) $alta->dato('pais')), '2', '3', '4'] as $final) {
            if (! $this->problemaSubdominio($base.$final, $alta)) {
                return $base.$final;
            }
        }

        return null;
    }

    /** Lo que lee `clinea:aplicar-ficha` en la instancia nueva. */
    public function ficha(Alta $alta): array
    {
        $d = $alta->datos;
        $especialidad = PasosAlta::especialidad($d);

        return [
            'pais' => $d['pais'],
            'clinica' => $d['clinica'],
            'especialidad' => $especialidad,
            'tipo' => match ($especialidad) {
                'Psicología' => 'psicologia',
                'Oftalmología', 'Optometría' => 'oftalmologia',
                default => 'medicina_general',
            },
            'telefono' => $d['telefono'],
            'direccion' => $d['direccion'],
            'doctor' => [
                'tratamiento' => $d['tratamiento'] ?: null,
                'nombre' => $d['doctor'],
                'correo' => $d['correo'],
                'junta' => $d['junta'] ?: null,
                'descripcion' => $d['descripcion'] ?: null,
            ],
            // Un día cerrado conserva una hora cualquiera válida: el EMR la exige.
            'horario' => array_map(fn ($h) => $h['abierto'] ? $h : ['abierto' => false, 'desde' => '08:00', 'hasta' => '17:00'], $d['horario']),
            'pausa' => $d['pausa'] ? ['desde' => $d['pausa_desde'], 'hasta' => $d['pausa_hasta']] : null,
            'duracion' => (int) $d['duracion'],
            'asistente' => $d['asistente'] ? ['nombre' => $d['asistente_nombre'], 'correo' => $d['asistente_correo']] : null,
            'administrador' => $d['administra'] === 'otra' ? ['nombre' => $d['admin_nombre'], 'correo' => $d['admin_correo']] : null,
            'receta' => ['diseno' => Recetas::DISENOS[$d['diseno']]['emr'], ...Recetas::colores($d)],
            'super_admin' => config('clinea.altas.super_admin'),
        ];
    }

    /** Quién recibe las claves: la persona que el doctor marcó como administradora. */
    public function administrador(Alta $alta): array
    {
        return $alta->dato('administra') === 'otra'
            ? ['nombre' => $alta->dato('admin_nombre'), 'correo' => $alta->dato('admin_correo')]
            : ['nombre' => trim($alta->dato('tratamiento').' '.$alta->dato('doctor')), 'correo' => $alta->dato('correo')];
    }

    /**
     * La siguiente por crear, para el proceso del servidor (null si no hay).
     * Una que quedó «creando» es de un proceso que se cortó (reinicio): como
     * solo corre uno a la vez, se vuelve a entregar y el script la retoma.
     */
    public function siguiente(): ?array
    {
        $alta = DB::transaction(function () {
            $alta = Alta::whereIn('estado', ['creando', 'aprobada'])
                ->orderByRaw("case estado when 'creando' then 0 else 1 end")->orderBy('aprobada_at')
                ->lockForUpdate()->first();
            $alta?->update(['estado' => 'creando', 'creando_at' => $alta->creando_at ?? now()]);

            return $alta;
        });

        return $alta ? [
            'id' => $alta->id,
            'subdominio' => $alta->subdominio,
            'whatsapp' => $alta->con_whatsapp,
            'ficha' => $this->ficha($alta),
            'logo' => $alta->logo ? base64_encode((string) Storage::get($alta->logo)) : null,
        ] : null;
    }

    /** @param list<array{rol: string, tipo: string, nombre: string, correo: string, clave: string}> $accesos */
    public function quedoLista(Alta $alta, array $accesos): void
    {
        if ($alta->estado !== 'creando') {
            throw new RuntimeException("El alta {$alta->id} no se estaba creando ({$alta->estado}).");
        }
        foreach ($accesos as $a) {
            if (! isset($a['rol'], $a['tipo'], $a['nombre'], $a['correo'], $a['clave'])) {
                throw new RuntimeException('Los accesos llegaron incompletos.');
            }
        }

        $alta->update(['estado' => 'lista', 'lista_at' => now(), 'detalle' => null, 'accesos' => array_values($accesos)]);
        $alta->suscripcion?->update(['instancia_lista_at' => $alta->suscripcion->instancia_lista_at ?? now()]);
        $this->mandarAccesos($alta);
    }

    public function seDetuvo(Alta $alta, string $detalle): void
    {
        if ($alta->estado !== 'creando') {
            throw new RuntimeException("El alta {$alta->id} no se estaba creando ({$alta->estado}).");
        }
        $alta->update(['estado' => 'error', 'detalle' => Str::limit(trim($detalle), 1500) ?: 'El servidor no dijo por qué.']);
        $this->avisos->alta($alta, 'error');
    }

    /**
     * Dos correos: a quien administra, los usuarios de su clínica; a FSTUDIOS,
     * esos mismos y el del súper administrador, que el cliente nunca ve.
     */
    public function mandarAccesos(Alta $alta): bool
    {
        if (! $alta->accesos) {
            return false;
        }
        $admin = $this->administrador($alta);

        try {
            Mail::to($admin['correo'], $admin['nombre'])->send(new AccesosClinica($alta, $admin));
            Mail::to(config('clinea.altas.super_admin'))->send(new AccesosClinica($alta, $admin, interno: true));
        } catch (Throwable $e) {
            Log::error("No se pudieron enviar los accesos del alta {$alta->id}", ['error' => $e->getMessage()]);

            return false;
        }
        $alta->update(['accesos_enviados_at' => now()]);

        return true;
    }

    /** Las contraseñas no se guardan más de lo necesario. */
    public function olvidarAccesos(): int
    {
        return Alta::whereNotNull('accesos')
            ->where('accesos_enviados_at', '<', now()->subDays(config('clinea.altas.dias_accesos')))
            ->update(['accesos' => null]);
    }

    /** «Dra. Ana Pérez» → tratamiento «Dra.» y nombre «Ana Pérez». */
    private static function separarTratamiento(string $nombre): array
    {
        $nombre = FormularioPublico::limpiar($nombre);
        if (preg_match('/^(dra|dr|licda|lic)\b\.?\s*(.+)$/iu', $nombre, $m)) {
            return ['tratamiento' => Str::ucfirst(Str::lower($m[1])).'.', 'doctor' => $m[2]];
        }

        return ['doctor' => $nombre];
    }
}
