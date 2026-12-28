<?php

namespace App\Http\Controllers;

use App\Models\Alta;
use App\Models\Suscripcion;
use App\Services\Altas;
use App\Support\FormularioPublico;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Panel: generar enlaces, revisar lo que llenó cada doctor y crear su instancia. */
class AltasController
{
    public function __construct(private Altas $altas) {}

    public function index()
    {
        return view('cuentas.altas', [
            'altas' => Alta::with('suscripcion')
                ->orderByRaw("case estado when 'error' then 0 when 'enviada' then 1 when 'creando' then 2 when 'aprobada' then 3 when 'abierta' then 4 when 'lista' then 5 else 6 end")
                ->latest('updated_at')->paginate(30),
        ]);
    }

    public function store(Request $request)
    {
        $request->merge(['para' => FormularioPublico::limpiar($request->input('para'))]);
        $datos = $request->validate([
            'para' => ['required', 'string', 'max:120'],
            'pais' => ['nullable', Rule::in(array_keys(config('clinea.altas.paises')))],
        ], ['para.required' => 'Escribe para quién es, para reconocerlo en la lista.']);

        $alta = $this->altas->crear(
            array_filter(['pais' => $datos['pais'] ?? null]),
            conWhatsapp: $request->boolean('con_whatsapp'),
            para: $datos['para'],
        );

        return redirect()->route('altas.show', $alta)->with('ok', 'Enlace listo: cópialo o mándalo por WhatsApp.');
    }

    /** Para una suscripción que se pagó antes de existir el formulario, o cuya alta se anuló. */
    public function desdeSuscripcion(Suscripcion $suscripcion)
    {
        return redirect()->route('altas.show', $this->altas->paraSuscripcion($suscripcion));
    }

    public function show(Alta $alta)
    {
        return view('cuentas.alta', [
            'a' => $alta, 'd' => $alta->datos ?? [], 'pendientes' => $alta->pasosPendientes(),
            'administrador' => $this->altas->administrador($alta),
            'sugerido' => $alta->subdominio ?? $this->altas->sugerirSubdominio($alta),
        ]);
    }

    public function crear(Request $request, Alta $alta)
    {
        // Lo que José aprueba es lo que tiene en pantalla: si el doctor corrigió
        // algo mientras tanto, que lo vuelva a mirar.
        if (! hash_equals($alta->huella(), (string) $request->string('huella'))) {
            return redirect()->route('altas.show', $alta)->with('error', 'El doctor cambió sus datos mientras los revisabas. Dales otra mirada antes de crear la clínica.');
        }
        try {
            $this->altas->aprobar($alta, mb_strtolower(trim((string) $request->string('subdominio'))), $request->boolean('con_whatsapp'));
        } catch (RuntimeException $e) {
            return redirect()->route('altas.show', $alta)->with('error', $e->getMessage())->withInput();
        }

        return redirect()->route('altas.show', $alta)->with('ok', 'En cola: el servidor empieza a crearla en menos de un minuto.');
    }

    public function enlace(Alta $alta)
    {
        abort_unless($alta->editable(esDelEquipo: true), 409);
        $this->altas->renovarEnlace($alta);

        return redirect()->route('altas.show', $alta)->with('ok', 'Enlace nuevo generado; el anterior ya no sirve.');
    }

    public function accesos(Alta $alta)
    {
        return redirect()->route('altas.show', $alta)->with(...($this->altas->mandarAccesos($alta)
            ? ['ok', 'Accesos enviados otra vez.']
            : ['error', 'No se pudieron enviar los accesos.']));
    }

    public function anular(Alta $alta)
    {
        // Una que ya empezó a crearse dejó cosas en el servidor: no se esconde.
        abort_unless(in_array($alta->estado, ['abierta', 'enviada'], true), 409);
        $alta->update(['estado' => 'anulada', 'subdominio' => null]);

        return redirect()->route('altas.index')->with('ok', 'Formulario anulado: su enlace ya no abre.');
    }

    public function logo(Alta $alta)
    {
        abort_unless($alta->logo && Storage::exists($alta->logo), 404);

        return response(Storage::get($alta->logo), 200, ['Content-Type' => 'image/png']);
    }
}
