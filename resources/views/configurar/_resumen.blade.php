{{-- Todo lo que escribió el doctor. Lo usan su resumen y el panel de José ($editar: función paso → enlace). --}}
@php
  use App\Support\PasosAlta;
  use App\Support\Recetas;
  $hora = fn ($h) => \Illuminate\Support\Carbon::createFromFormat('H:i', $h)->locale('es')->isoFormat('h:mm a');
  $dias = [];
  foreach ($datos['horario'] ?? [] as $i => $h) {
      $dias[PasosAlta::DIAS[$i]] = ($h['abierto'] ?? false) && $h['desde'] && $h['hasta'] ? $hora($h['desde']).' a '.$hora($h['hasta']) : null;
  }
  $bloques = [
    'clinica' => [
      'País' => config('clinea.paises.'.($datos['pais'] ?? '')),
      'Clínica' => $datos['clinica'] ?? null,
      'Especialidad' => PasosAlta::especialidad($datos),
      'Teléfono' => $datos['telefono'] ?? null,
      'Dirección' => $datos['direccion'] ?? null,
    ],
    'doctor' => [
      'Nombre' => trim(($datos['tratamiento'] ?? '').' '.($datos['doctor'] ?? '')),
      'En la firma' => PasosAlta::junta($datos) ?: 'Sin número',
      'Bajo su nombre' => ($datos['descripcion'] ?? '') ?: PasosAlta::especialidad($datos),
      'Correo' => $datos['correo'] ?? null,
    ],
    'horario' => [
      'Cada cita' => isset($datos['duracion']) ? $datos['duracion'].' minutos' : null,
      ...array_filter($dias),
      'Cerrado' => implode(', ', array_keys(array_filter($dias, fn ($d) => $d === null))) ?: null,
      'Al mediodía' => ($datos['pausa'] ?? false) ? 'Cierra de '.$hora($datos['pausa_desde']).' a '.$hora($datos['pausa_hasta']) : 'No cierra',
    ],
    'equipo' => [
      'Asistente' => match ($datos['asistente'] ?? null) {
        true => $datos['asistente_nombre'].' · '.$datos['asistente_correo'], false => 'No tiene', default => null,
      },
      'Administra' => $administrador['nombre'],
      'Recibe los accesos' => $administrador['correo'],
    ],
    'receta' => [
      'Logo' => $alta->logo ? 'Sí' : 'Sin logo',
      'Modelo' => Recetas::DISENOS[$datos['diseno'] ?? '']['nombre'] ?? null,
      'Colores' => Recetas::nombreColores($datos),
    ],
  ];
@endphp
@foreach ($bloques as $clave => $lineas)
  <section class="ficha resumen {{ in_array($clave, $pendientes, true) ? 'falta' : '' }}">
    <div class="resumen-tit">
      <h2>{{ PasosAlta::PASOS[$clave] }}</h2>
      @if ($editar)<a class="btn" href="{{ $editar($clave) }}">{{ in_array($clave, $pendientes, true) ? 'Completar' : 'Cambiar' }}</a>@endif
    </div>
    @if (in_array($clave, $pendientes, true))<p class="err">Falta completar este paso.</p>@endif
    <dl>
      @foreach (array_filter($lineas, fn ($x) => filled($x)) as $t => $x)<dt>{{ $t }}</dt><dd>{{ $x }}</dd>@endforeach
    </dl>
    @if ($clave === 'receta' && ! in_array('receta', $pendientes, true))
      <div class="papel" data-diseno="{{ $datos['diseno'] }}" style="max-width:460px;margin-top:16px" role="img" aria-label="Muestra de la receta"></div>
    @endif
  </section>
@endforeach
@if (! in_array('receta', $pendientes, true))
@push('script')
@include('configurar._muestras')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
  var c = @json(Recetas::colores($datos)), clave = @json($datos['colores']);
  Muestras.pintar({ colores: c.paleta ? Muestras.paletas[clave] : Muestras.armar(c.principal, c.acento), logo: @json($logoUrl) });
})();
</script>
@endpush
@endif
