<?php

namespace App\Http\Controllers;

use App\Models\Alta;
use App\Services\Altas;
use App\Services\Bienvenidas;
use App\Support\PaletaDesdeLogo;
use App\Support\PasosAlta;
use App\Support\Recetas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * «Configura tu clínica»: el doctor entra con su enlace (sin cuenta ni
 * contraseña: la clave va en la dirección), llena un paso a la vez y cada paso
 * queda guardado. Puede volver y corregir hasta que se empieza a crear.
 */
class ConfigurarController
{
    private const LOGO_LADO = 800;

    public function __construct(private Altas $altas) {}

    public function inicio(string $token)
    {
        $alta = $this->alta($token);
        if ($alta->enviada_at && $alta->estado !== 'abierta') {
            return $this->pagina('configurar.enviado', $alta);
        }

        return redirect()->route('configurar.paso', [$token, $alta->pasosPendientes()[0] ?? 'revisar']);
    }

    public function paso(string $token, string $paso)
    {
        $alta = $this->alta($token);
        if (! $this->editable($alta)) {
            return redirect()->route('configurar', $token);
        }

        return $this->pagina("configurar.{$paso}", $alta, ['paso' => $paso, 'pendientes' => $alta->pasosPendientes()]);
    }

    public function guardar(Request $request, string $token, string $paso)
    {
        $alta = $this->alta($token);
        if (! $this->editable($alta)) {
            return redirect()->route('configurar', $token);
        }

        $enviado = PasosAlta::limpiar($paso, $request->all());
        $datos = array_replace($alta->datos ?? [], $enviado);
        $v = PasosAlta::validador($paso, $datos);
        if ($v->fails()) {
            // Con la ruta escrita y no back(): estas páginas no mandan Referer.
            return redirect()->route('configurar.paso', [$token, $paso])->withErrors($v)->withInput($enviado);
        }
        $alta->update(['datos' => $datos]);

        // Con todo completo es una corrección: de vuelta al resumen.
        $pendientes = $alta->pasosPendientes();
        $claves = array_keys(PasosAlta::PASOS);
        $siguiente = $pendientes
            ? $claves[array_search($paso, $claves, true) + 1] ?? $pendientes[0]
            : 'revisar';

        return redirect()->route('configurar.paso', [$token, $siguiente]);
    }

    /** Llega ya reducido por el navegador. Se vuelve a dibujar: nunca se guarda el archivo tal como vino. */
    public function subirLogo(Request $request, string $token)
    {
        $alta = $this->alta($token);
        abort_unless($this->editable($alta), 409);

        $archivo = $request->file('logo');
        $tamano = $archivo?->isValid() ? @getimagesize($archivo->getRealPath()) : false;
        $imagen = $tamano && $tamano[0] * $tamano[1] <= 25_000_000
            ? @imagecreatefromstring((string) file_get_contents($archivo->getRealPath()))
            : false;
        if (! $imagen) {
            return response()->json(['error' => 'No pudimos leer esa imagen. Prueba con una foto o un archivo PNG o JPG.'], 422);
        }

        imagepalettetotruecolor($imagen);
        $escala = min(1, self::LOGO_LADO / max(imagesx($imagen), imagesy($imagen)));
        [$ancho, $alto] = [max(1, (int) round(imagesx($imagen) * $escala)), max(1, (int) round(imagesy($imagen) * $escala))];
        $lienzo = imagecreatetruecolor($ancho, $alto);
        imagealphablending($lienzo, false);
        imagesavealpha($lienzo, true);
        imagecopyresampled($lienzo, $imagen, 0, 0, 0, 0, $ancho, $alto, imagesx($imagen), imagesy($imagen));

        $ruta = "altas/{$alta->id}-".Str::random(16).'.png';
        Storage::makeDirectory('altas');
        imagepng($lienzo, Storage::path($ruta), 9);
        $colores = PaletaDesdeLogo::extraer(Storage::path($ruta));

        $anterior = $alta->logo;
        $alta->update(['logo' => $ruta, 'datos' => array_replace($alta->datos ?? [], [
            'logo_principal' => $colores['pri'] ?? null,
            'logo_acento' => $colores['acc'] ?? null,
            'colores' => $colores ? 'logo' : ($alta->dato('colores') === 'logo' ? null : $alta->dato('colores')),
        ])]);
        if ($anterior) {
            Storage::delete($anterior);
        }

        return response()->json([
            'url' => route('configurar.logo', $token).'?v='.Str::random(6),
            'principal' => $colores['pri'] ?? null,
            'acento' => $colores['acc'] ?? null,
        ]);
    }

    public function quitarLogo(string $token)
    {
        $alta = $this->alta($token);
        abort_unless($this->editable($alta), 409);
        if ($alta->logo) {
            Storage::delete($alta->logo);
        }
        $alta->update(['logo' => null, 'datos' => array_replace($alta->datos ?? [], [
            'logo_principal' => null, 'logo_acento' => null,
            'colores' => $alta->dato('colores') === 'logo' ? null : $alta->dato('colores'),
        ])]);

        return response()->json(['ok' => true]);
    }

    public function logo(string $token): Response
    {
        $alta = $this->alta($token);
        abort_unless($alta->logo && Storage::exists($alta->logo), 404);

        return response(Storage::get($alta->logo), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** La letra de las recetas (Poppins). Sin extensión en la ruta: nginx no la busca entre los archivos de la landing. */
    public function fuente(string $peso): Response
    {
        return response()->file(resource_path("marca/Poppins-{$peso}.ttf"), [
            'Content-Type' => 'font/ttf', 'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    public function enviar(Request $request, string $token)
    {
        $alta = $this->alta($token);
        if (! $this->editable($alta)) {
            return redirect()->route('configurar', $token);
        }
        if ($pendientes = $alta->pasosPendientes()) {
            return redirect()->route('configurar.paso', [$token, $pendientes[0]]);
        }

        $notas = trim((string) preg_replace('/[<>{}`\\\\]+/u', ' ', (string) $request->string('notas')));
        $alta->update(['datos' => array_replace($alta->datos, ['notas' => Str::limit($notas, 1500, '')])]);
        // Si José está corrigiendo una que se detuvo, sigue detenida hasta que él la reintente.
        if ($alta->estado !== 'error') {
            $this->altas->enviar($alta);
        }

        return redirect()->route('configurar', $token);
    }

    private function alta(string $token): Alta
    {
        $alta = Alta::porToken($token);
        if (! $alta || $alta->estado === 'anulada' || $alta->vencida()) {
            abort(response()->view('configurar.cerrado', $this->comunes(), 404));
        }

        return $alta;
    }

    private function editable(Alta $alta): bool
    {
        return $alta->editable(esDelEquipo: auth()->check());
    }

    private function pagina(string $vista, Alta $alta, array $mas = [])
    {
        return response()->view($vista, [
            'alta' => $alta, 'token' => $alta->token, 'datos' => $alta->datos ?? [],
            'administrador' => $this->altas->administrador($alta),
            ...$this->comunes(), ...$mas,
        ])->header('Cache-Control', 'no-store, private');
    }

    private function comunes(): array
    {
        $whatsapp = (string) config('clinea.whatsapp_soporte');

        return [
            'ayuda' => 'https://wa.me/'.$whatsapp.'?text='.rawurlencode('Hola, estoy llenando el formulario para configurar mi clínica en Clinea y tengo una duda.'),
            'ayudaVisible' => Bienvenidas::telefonoVisible($whatsapp),
            'horas' => config('clinea.horas_instancia'),
        ];
    }
}
