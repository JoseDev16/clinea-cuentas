@php $claves = array_keys(\App\Support\PasosAlta::PASOS); $anterior = $claves[array_search($paso, $claves, true) - 1] ?? null; @endphp
<div class="pie-paso">
  @if ($anterior)<a class="btn" href="{{ route('configurar.paso', [$token, $anterior]) }}">← Atrás</a>@endif
  <button class="btn btn-primary">Guardar y seguir</button>
</div>
<p class="guardado">Cada paso queda guardado. Puedes cerrar y volver después con este mismo enlace.</p>
