@extends('configurar._marco')
@section('titulo', 'Este enlace ya no está activo')
@section('contenido')
<div class="ficha" style="margin-top:28px">
  <h1 style="margin-top:4px">Este enlace ya no está activo</h1>
  <p>Puede que haya vencido, que te hayamos mandado uno más nuevo o que falte una parte de la dirección. Revisa que la copiaste completa, o escríbenos y te mandamos otro.</p>
  <p style="margin-top:20px"><a class="btn btn-primary" href="{{ $ayuda }}" target="_blank" rel="noopener noreferrer">Pedir un enlace nuevo por WhatsApp</a></p>
</div>
@endsection
