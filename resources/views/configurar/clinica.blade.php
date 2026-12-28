@extends('configurar._marco')
@section('titulo', 'Configura tu clínica')
@php $v = fn ($k, $def = '') => old($k, $datos[$k] ?? $def); $paises = config('clinea.altas.paises'); @endphp
@section('contenido')
<h1>Configura tu clínica en Clinea</h1>
<p class="intro">Son 5 pasos cortos, unos 5 minutos. Con lo que escribas dejamos tu clínica lista para que empieces a atender.</p>
<form method="POST" action="{{ route('configurar.paso', [$token, 'clinica']) }}" novalidate>
  <div class="ficha">
    <div class="campo {{ $errors->has('pais') ? 'con-error' : '' }}" role="radiogroup" aria-labelledby="r-pais">
      <span class="rotulo" id="r-pais">¿En qué país está tu clínica?</span>
      <div class="opciones">
        @foreach ($paises as $clave => $p)
          <label class="opcion"><input type="radio" name="pais" value="{{ $clave }}" @checked($v('pais') === $clave)><span>{{ $p['bandera'] }} {{ config("clinea.paises.{$clave}") }}</span></label>
        @endforeach
      </div>
      @error('pais')<p class="err" role="alert">{{ $message }}</p>@enderror
      <p class="ayuda">De aquí salen tu moneda, el prefijo de los teléfonos y cómo se llama tu registro médico.</p>
    </div>

    <x-campo nombre="clinica" etiqueta="Nombre de tu clínica o consultorio" ayuda="Como quieres que lo lean tus pacientes en las recetas y los mensajes.">
      <input id="clinica" name="clinica" value="{{ $v('clinica') }}" maxlength="120" autocomplete="organization">
    </x-campo>

    <x-campo nombre="especialidad" etiqueta="Especialidad">
      <select id="especialidad" name="especialidad">
        <option value="">Escoge una…</option>
        @foreach (config('clinea.altas.especialidades') as $e)<option @selected($v('especialidad') === $e)>{{ $e }}</option>@endforeach
        <option value="otra" @selected($v('especialidad') === 'otra')>Otra…</option>
      </select>
    </x-campo>
    <x-campo nombre="especialidad_otra" etiqueta="¿Cuál es tu especialidad?" data-si="especialidad=otra">
      <input id="especialidad_otra" name="especialidad_otra" value="{{ $v('especialidad_otra') }}" maxlength="120">
    </x-campo>
    <p class="ayuda">¿Tu clínica es dental o veterinaria? Esas las preparamos aparte: <a href="{{ $ayuda }}" target="_blank" rel="noopener noreferrer">escríbenos por WhatsApp</a>.</p>
  </div>

  <div class="ficha">
    <x-campo nombre="telefono" etiqueta="Teléfono de la clínica" ayuda="Al que llaman o escriben tus pacientes. Sale en tus recetas y para reagendar citas.">
      <input id="telefono" name="telefono" type="tel" inputmode="tel" value="{{ $v('telefono') }}" maxlength="30" placeholder="2222-3333" autocomplete="off">
    </x-campo>
    <x-campo nombre="direccion" etiqueta="Dirección" ayuda="Con la ciudad, como se la darías a un paciente.">
      <input id="direccion" name="direccion" value="{{ $v('direccion') }}" maxlength="200" autocomplete="street-address">
    </x-campo>
  </div>
  @include('configurar._pie')
</form>
@endsection
