{{-- Un dato del formulario: etiqueta, control, ayuda y error, siempre en ese orden. --}}
@props(['nombre', 'etiqueta', 'ayuda' => null, 'opcional' => false])
<div {{ $attributes->class(['campo', 'con-error' => $errors->has($nombre)]) }}>
  <label for="{{ $nombre }}">{{ $etiqueta }}@if ($opcional) <span class="opcional">(opcional)</span>@endif</label>
  {{ $slot }}
  @error($nombre)<p class="err" role="alert">{{ $message }}</p>@enderror
  @if ($ayuda)<p class="ayuda">{{ $ayuda }}</p>@endif
</div>
