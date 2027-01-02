<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pide a una instancia demo de Clinea un acceso de demostración (7 días).
 * Una médica por país —«sv» (demo.clinea.app, la de siempre), «hn»
 * (demohn) y «gt» (demogt)— y sus gemelas dentales «odonto», «odontohn» y
 * «odontogt», con odontograma y tratamientos. Del otro lado: App\Http\Controllers\Api\AccesoDemoController del EMR.
 */
class InstanciaDemo
{
    public const CUENTA_EXISTENTE = 'cuenta_existente';

    /** La demo de psicología (psico.clinea.app), una sola para todos los países. */
    public const PSICO = 'psico';

    public const INSTANCIAS = ['sv', 'hn', 'gt', 'odonto', 'odontohn', 'odontogt', self::PSICO];

    /** La demo médica de cada país (El Salvador es la de siempre: «sv»). */
    private const POR_PAIS = ['HN' => 'hn', 'GT' => 'gt'];

    /** La especialidad del formulario que va a las demos dentales. */
    public const ODONTOLOGIA = 'Odontología';

    /** La que va a la demo de psicología. */
    public const PSICOLOGIA = 'Psicología';

    public function configurada(string $instancia = 'sv'): bool
    {
        return filled($this->config($instancia)['token']);
    }

    /**
     * A qué demo va un doctor según su país y su especialidad. Los odontólogos
     * van a la demo dental (la de Honduras si es de allá), los psicólogos a la
     * de psicología y los demás a la médica de su país. Una demo sin token no existe: se cae a la siguiente
     * (dental de Honduras → dental de El Salvador → médica).
     */
    public function para(?string $pais, ?string $especialidad = null): string
    {
        $medica = self::POR_PAIS[strtoupper((string) $pais)] ?? 'sv';

        if ($especialidad === self::ODONTOLOGIA) {
            // odonto (SV), odontohn, odontogt.
            $dental = 'odonto'.($medica === 'sv' ? '' : $medica);
            foreach ([$dental, 'odonto'] as $instancia) {
                if ($this->configurada($instancia)) {
                    return $instancia;
                }
            }
        }

        if ($especialidad === self::PSICOLOGIA && $this->configurada(self::PSICO)) {
            return self::PSICO;
        }

        return $this->configurada($medica) ? $medica : 'sv';
    }

    /** Dónde vive cada demo, para el panel («demohn.clinea.app»). */
    public function dominio(string $instancia): string
    {
        return (string) parse_url((string) $this->config($instancia)['url'], PHP_URL_HOST);
    }

    /**
     * @return array{url: string, correo: string, password: string, expira_en: string, nuevo: bool}
     *
     * @throws RuntimeException con el mensaje CUENTA_EXISTENTE si el correo es de una cuenta real
     */
    public function crearAcceso(string $nombre, string $correo, string $especialidad, ?string $pais = null, string $instancia = 'sv', ?string $telefono = null): array
    {
        if (! $this->configurada($instancia)) {
            throw new RuntimeException("Falta el token de la demo «{$instancia}» en el .env");
        }

        try {
            $r = $this->cliente($instancia)
                ->timeout(20)
                ->post('/api/accesos-demo', [
                    'nombre' => $nombre,
                    'correo' => $correo,
                    'especialidad' => $especialidad,
                    // El membrete de muestra lleva una dirección de ese país.
                    'pais' => $pais,
                    // Tere le ofrece enviarle ahí el recordatorio de prueba.
                    'telefono' => $telefono,
                ])
                ->throw()
                ->json();
        } catch (RequestException $e) {
            if ($e->response->status() === 409) {
                throw new RuntimeException(self::CUENTA_EXISTENTE);
            }
            throw $e;
        }

        if (empty($r['password']) || empty($r['url']) || empty($r['expira_en'])) {
            throw new RuntimeException('La instancia demo no devolvió el acceso: '.json_encode(array_keys($r ?? [])));
        }

        return $r;
    }

    /**
     * Más días para una demo, con su mismo usuario y contraseña. Null si en la
     * instancia ese correo ya no es una demo.
     *
     * @return array{url: string, correo: string, expira_en: string}|null
     */
    public function extender(string $correo, CarbonInterface $hasta, string $instancia = 'sv'): ?array
    {
        if (! $this->configurada($instancia)) {
            throw new RuntimeException("Falta el token de la demo «{$instancia}» en el .env");
        }

        $r = $this->cliente($instancia)->timeout(20)
            ->post('/api/accesos-demo/extender', ['correo' => $correo, 'expira_en' => $hasta->toIso8601String()]);

        if ($r->status() === 404 && $r->json('error') === 'no_es_demo') {
            return null;
        }
        $datos = $r->throw()->json();
        if (empty($datos['url']) || empty($datos['expira_en'])) {
            throw new RuntimeException('La instancia demo no confirmó la extensión.');
        }

        return $datos;
    }

    /**
     * Si cada doctor entró a su demo y cuándo, por correo. Los correos que en
     * esa demo no son (o ya no son) un acceso de demostración no vienen.
     *
     * @param  list<string>  $correos
     * @return array<string, array{primer_ingreso_en: ?string, ultimo_ingreso_en: ?string, ingresos: int, expira_en: ?string}>
     */
    public function actividad(array $correos, int $timeout = 15, string $instancia = 'sv'): array
    {
        if (! $this->configurada($instancia) || $correos === []) {
            return [];
        }

        $r = $this->cliente($instancia)
            ->timeout($timeout)
            ->get('/api/accesos-demo/actividad', ['correos' => array_values($correos)])
            ->throw()
            ->json('demos', []);

        return collect($r)->keyBy(fn ($d) => mb_strtolower($d['correo']))->all();
    }

    /** Lo que el doctor hizo en su demo, en orden (perfil + eventos). */
    public function historial(string $correo, string $instancia = 'sv', int $timeout = 8): ?array
    {
        if (! $this->configurada($instancia)) {
            return null;
        }

        $r = $this->cliente($instancia)->timeout($timeout)
            ->get('/api/accesos-demo/historial', ['correo' => $correo]);

        return $r->status() === 404 ? null : $r->throw()->json();
    }

    private function cliente(string $instancia): PendingRequest
    {
        $c = $this->config($instancia);

        return Http::baseUrl(rtrim((string) $c['url'], '/'))
            ->withToken($c['token'])
            ->acceptJson();
    }

    /** @return array{url: ?string, token: ?string} */
    private function config(string $instancia): array
    {
        return $instancia !== 'sv' && in_array($instancia, self::INSTANCIAS, true)
            ? config("clinea.demo.{$instancia}")
            : ['url' => config('clinea.demo.url'), 'token' => config('clinea.demo.token')];
    }
}
