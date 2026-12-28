@extends('configurar._marco')
@section('titulo', 'Revisa y envía')
@php
  $logoUrl = $alta->logo ? route('configurar.logo', $token).'?v='.substr(md5($alta->logo), 0, 6) : null;
  $editar = fn ($p) => route('configurar.paso', [$token, $p]);
@endphp
@push('estilo')
<style>
.resumen-tit{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:8px}
.resumen-tit .btn{min-height:44px;padding:8px 18px;font-size:16px}
.resumen dl{display:grid;grid-template-columns:170px 1fr;gap:7px 14px}
.resumen dt{color:var(--muted)}
.resumen dd{font-weight:600;overflow-wrap:anywhere}
.falta{border-color:#C2410C}
@media (max-width:620px){.resumen dl{grid-template-columns:1fr;gap:0}.resumen dd{margin-bottom:9px}}
</style>
@endpush
@section('contenido')
<h1>Revisa que todo esté bien</h1>
<p class="intro">Así vamos a crear tu clínica. Si algo no está bien, tócalo y cámbialo.</p>
@include('configurar._resumen')
<form method="POST" action="{{ route('configurar.enviar', $token) }}">
  <div class="ficha">
    <label class="rotulo" for="notas">¿Algo más que debamos saber? <span class="opcional">(opcional)</span></label>
    <textarea id="notas" name="notas" rows="4" maxlength="1500" placeholder="Otro doctor que atiende contigo, tus servicios y precios, un segundo consultorio…">{{ $datos['notas'] ?? '' }}</textarea>
  </div>
  <div class="pie-paso">
    @if ($pendientes)
      <a class="btn btn-primary" href="{{ route('configurar.paso', [$token, $pendientes[0]]) }}">Completar lo que falta</a>
    @else
      <button class="btn btn-primary">Enviar mis datos</button>
    @endif
  </div>
  <p class="guardado">Después de enviarlos los revisamos y en menos de {{ $horas }} horas te llegan los accesos a <b>{{ $administrador['correo'] }}</b>.</p>
</form>
@endsection
