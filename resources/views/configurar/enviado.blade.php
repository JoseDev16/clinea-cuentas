@extends('configurar._marco')
@section('titulo', 'Recibimos tus datos')
@section('contenido')
<div class="ficha" style="margin-top:28px;border-top:6px solid var(--{{ $alta->estado === 'lista' ? 'ok' : 'teal' }})">
  @if ($alta->estado === 'lista')
    <h1 style="margin-top:4px">Tu clínica ya está lista 🎉</h1>
    <p>Los accesos llegaron a <b>{{ $administrador['correo'] }}</b>. Si no los ves, busca en «Spam» o «Promociones».</p>
    <p style="margin-top:20px"><a class="btn btn-primary" href="https://{{ $alta->dominio() }}">Entrar a {{ $alta->dominio() }}</a></p>
  @elseif ($alta->estado === 'enviada')
    <h1 style="margin-top:4px">¡Listo! Recibimos los datos de {{ $alta->nombre() }}</h1>
    @if ($alta->pasosPendientes())
      <p class="err">Quedó algo sin completar en tu último cambio.</p>
      <p style="margin-top:14px"><a class="btn btn-primary" href="{{ route('configurar.paso', [$token, 'revisar']) }}">Completar lo que falta</a></p>
    @else
      <p>Los estamos revisando. En menos de {{ $horas }} horas te llegan los accesos a <b>{{ $administrador['correo'] }}</b>, y te escribimos por WhatsApp para acompañarte en tu primer ingreso.</p>
      <p style="margin-top:20px"><a class="btn" href="{{ route('configurar.paso', [$token, 'revisar']) }}">Ver o cambiar mis datos</a></p>
      <p class="ayuda">Puedes corregir lo que quieras mientras no hayamos empezado a crearla.</p>
    @endif
  @else
    <h1 style="margin-top:4px">Estamos creando {{ $alta->nombre() }}</h1>
    <p>Ya casi está. En cuanto termine te llegan los accesos a <b>{{ $administrador['correo'] }}</b>.</p>
    @if ($alta->editable(auth()->check()))<p style="margin-top:20px"><a class="btn" href="{{ route('configurar.paso', [$token, 'revisar']) }}">Corregir los datos (equipo de Clinea)</a></p>@endif
  @endif
</div>
<p class="guardado">¿Dudas? Escríbenos por WhatsApp al <a href="{{ $ayuda }}" target="_blank" rel="noopener noreferrer">{{ $ayudaVisible }}</a>.</p>
@endsection
