@extends('configurar._marco')
@section('titulo', 'Tu equipo')
@php
  $v = fn ($k, $def = '') => old($k, $datos[$k] ?? $def);
  $asistente = $v('asistente', null);
  $asistente = $asistente === null || $asistente === '' ? null : (bool) $asistente;
  $doctor = trim(($datos['tratamiento'] ?? '').' '.($datos['doctor'] ?? ''));
@endphp
@section('contenido')
<h1>¿Quién más usará Clinea?</h1>
<p class="intro">Cada persona entra con su propio correo y contraseña, y ve solo lo que le toca.</p>
<form method="POST" action="{{ route('configurar.paso', [$token, 'equipo']) }}" novalidate>
  <div class="ficha">
    <div class="campo {{ $errors->has('asistente') ? 'con-error' : '' }}" role="radiogroup" aria-labelledby="r-asi">
      <span class="rotulo" id="r-asi">¿Trabajas con asistente o secretaria?</span>
      <div class="opciones">
        <label class="opcion"><input type="radio" name="asistente" value="1" @checked($asistente === true)><span>Sí, tengo asistente</span></label>
        <label class="opcion"><input type="radio" name="asistente" value="0" @checked($asistente === false)><span>No, atiendo solo</span></label>
      </div>
      @error('asistente')<p class="err" role="alert">{{ $message }}</p>@enderror
    </div>
    <div data-si="asistente=1">
      <p class="ayuda" style="margin-top:14px">Tu asistente agenda, recibe a los pacientes y cobra. No ve las notas de tus consultas.</p>
      <x-campo nombre="asistente_nombre" etiqueta="Nombre de tu asistente"><input id="asistente_nombre" name="asistente_nombre" value="{{ $v('asistente_nombre') }}" maxlength="120" autocomplete="off"></x-campo>
      <x-campo nombre="asistente_correo" etiqueta="Correo de tu asistente"><input id="asistente_correo" name="asistente_correo" type="email" inputmode="email" value="{{ $v('asistente_correo') }}" maxlength="160" autocomplete="off" autocapitalize="none"></x-campo>
    </div>
    <p class="ayuda" data-si="asistente=0" style="margin-top:14px">Dejamos Clinea para que tú mismo agendes, atiendas y cobres. Si más adelante contratas a alguien, lo agregas.</p>
  </div>

  <div class="ficha">
    <div class="campo {{ $errors->has('administra') ? 'con-error' : '' }}" role="radiogroup" aria-labelledby="r-adm">
      <span class="rotulo" id="r-adm">¿Quién administra la clínica?</span>
      <p class="ayuda" style="margin:-2px 0 10px">Puede cambiar horarios, precios y usuarios. <b>A su correo le llegan todos los accesos</b> cuando la clínica esté lista.</p>
      <div class="opciones">
        <label class="opcion" style="flex-basis:220px"><input type="radio" name="administra" value="doctor" @checked($v('administra', 'doctor') === 'doctor')><span>{{ $doctor ?: 'El doctor' }}</span></label>
        <label class="opcion" style="flex-basis:220px"><input type="radio" name="administra" value="otra" @checked($v('administra') === 'otra')><span>Otra persona</span></label>
      </div>
      @error('administra')<p class="err" role="alert">{{ $message }}</p>@enderror
    </div>
    <p class="ayuda" data-si="administra=doctor" style="margin-top:14px">Los accesos llegarán a <b>{{ $datos['correo'] ?? 'tu correo' }}</b>.</p>
    <div data-si="administra=otra">
      <x-campo nombre="admin_nombre" etiqueta="Nombre de quien administra"><input id="admin_nombre" name="admin_nombre" value="{{ $v('admin_nombre') }}" maxlength="120" autocomplete="off"></x-campo>
      <x-campo nombre="admin_correo" etiqueta="Correo de quien administra"><input id="admin_correo" name="admin_correo" type="email" inputmode="email" value="{{ $v('admin_correo') }}" maxlength="160" autocomplete="off" autocapitalize="none"></x-campo>
    </div>
  </div>
  @include('configurar._pie')
</form>
@endsection
