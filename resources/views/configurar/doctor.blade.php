@extends('configurar._marco')
@section('titulo', 'El doctor')
@php
  $v = fn ($k, $def = '') => old($k, $datos[$k] ?? $def);
  $pais = config('clinea.altas.paises.'.($datos['pais'] ?? 'SV'));
  $libre = in_array($datos['especialidad'] ?? '', config('clinea.altas.junta_opcional'), true);
@endphp
@section('contenido')
<h1>¿Quién atiende?</h1>
<p class="intro">Estos datos salen en el encabezado y en la firma de tus recetas. Si en tu clínica atiende más de un doctor, pon aquí al principal: a los demás los agregamos después.</p>
<form method="POST" action="{{ route('configurar.paso', [$token, 'doctor']) }}" novalidate>
  <div class="ficha">
    <div class="campo {{ $errors->has('tratamiento') ? 'con-error' : '' }}" role="radiogroup" aria-labelledby="r-trat">
      <span class="rotulo" id="r-trat">¿Cómo te presentas?</span>
      <div class="opciones">
        @foreach (\App\Support\PasosAlta::TRATAMIENTOS as $t)
          <label class="opcion" style="flex-basis:90px"><input type="radio" name="tratamiento" value="{{ $t }}" @checked($v('tratamiento', null) === $t)><span>{{ $t ?: 'Solo mi nombre' }}</span></label>
        @endforeach
      </div>
      @error('tratamiento')<p class="err" role="alert">{{ $message }}</p>@enderror
    </div>
    <x-campo nombre="doctor" etiqueta="Nombre completo" ayuda="Sin el «Dr.» o «Dra.»: ya lo escogiste arriba.">
      <input id="doctor" name="doctor" value="{{ $v('doctor') }}" maxlength="120" autocomplete="name">
    </x-campo>
    <x-campo nombre="junta" :etiqueta="$pais['junta'].' ('.$pais['sigla'].')'" :opcional="$libre"
      :ayuda="'El de tu '.$pais['entidad'].'. Si es de otra junta o colegio, escríbelo con sus siglas'.($pais['sigla'] === 'JVPM' ? ', por ejemplo «JVPP 1234».' : '.')">
      <input id="junta" name="junta" value="{{ $v('junta') }}" maxlength="40" autocomplete="off">
    </x-campo>
    <x-campo nombre="descripcion" etiqueta="Línea debajo de tu nombre" opcional
      :ayuda="'Por ejemplo «Especialista en…» o tu universidad. Si la dejas vacía ponemos «'.\App\Support\PasosAlta::especialidad($datos).'».'">
      <input id="descripcion" name="descripcion" value="{{ $v('descripcion') }}" maxlength="100">
    </x-campo>
  </div>
  <div class="ficha">
    <x-campo nombre="correo" etiqueta="Tu correo" ayuda="Con este correo entrarás a Clinea. Revísalo bien: ahí te llega tu acceso.">
      <input id="correo" name="correo" type="email" inputmode="email" value="{{ $v('correo') }}" maxlength="160" autocomplete="email" autocapitalize="none">
    </x-campo>
  </div>
  @include('configurar._pie')
</form>
@endsection
