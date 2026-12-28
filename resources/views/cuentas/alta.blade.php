@extends('layouts.base')
@section('titulo', $a->nombre())
@php
  $logoUrl = $a->logo ? route('altas.logo', $a) : null;
  $revisable = in_array($a->estado, ['enviada', 'error'], true);
  $editable = $a->editable(esDelEquipo: true);
  $editar = $editable ? fn ($p) => route('configurar.paso', [$a->token, $p]) : null;
  $mensaje = 'Hola'.($a->para ? ' '.$a->para : '').', con este enlace configuras tu clínica en Clinea (unos 5 minutos). Lo que llenes se va guardando: '.$a->enlace();
@endphp
@push('head')
@if (in_array($a->estado, ['aprobada', 'creando'], true))<meta http-equiv="refresh" content="20">@endif
<style>
.grid{display:grid;grid-template-columns:1.25fr .75fr;gap:16px;margin-top:16px;align-items:start}
.lado{display:flex;flex-direction:column;gap:16px;position:sticky;top:16px}
.acciones{display:flex;flex-direction:column;gap:10px}
.ficha{background:#fff;border:1px solid var(--line);border-radius:16px;padding:18px 20px;margin-bottom:14px}
.resumen-tit{display:flex;justify-content:space-between;align-items:center;gap:12px;margin-bottom:8px}
.resumen-tit h2{margin:0}
.resumen dl{display:grid;grid-template-columns:150px 1fr;gap:6px 14px}
.resumen dt{color:var(--muted);font-size:14px}
.resumen dd{font-weight:500;overflow-wrap:anywhere}
.falta{border-color:rgba(194,65,12,.5)}
.sub{display:flex;align-items:center;gap:6px}
.sub input{flex:1;min-width:0;font-weight:600}
.marca{display:flex;align-items:center;gap:9px;min-height:44px;margin:8px 0;font-size:15px}
.marca input{width:20px;height:20px;min-height:0}
.enlace{font-size:13px;overflow-wrap:anywhere;background:var(--paper);border-radius:10px;padding:10px 12px;color:#4A535B}
.logo-panel{max-width:180px;max-height:90px;display:block;margin-top:10px}
@media (max-width:820px){.grid{grid-template-columns:1fr}.lado{position:static;order:-1}.resumen dl{grid-template-columns:1fr;gap:0}.resumen dd{margin-bottom:8px}}
</style>
@endpush
@section('cuerpo')
@include('cuentas._top')
<main class="wrap" style="padding-bottom:48px">
  <p style="margin-top:20px"><a href="{{ route('altas.index') }}">← Todas las instancias</a></p>
  <h1>{{ $a->nombre() }}</h1>
  <p><span class="badge a-{{ $a->estado }}">{{ $a->vencida() ? 'Enlace vencido' : $a->etiquetaEstado() }}</span>
    @if ($a->enviada_at)<span class="muted">Mandó sus datos el {{ $a->enviada_at->format('d/m/Y g:i a') }}</span>@endif
    @if ($a->suscripcion) · <a href="{{ route('cuentas.show', $a->suscripcion) }}">Ver su suscripción</a>@endif</p>

  <div class="grid">
    <div>
      @if ($a->dato('notas'))
        <section class="ficha" style="border-left:5px solid var(--amber)"><h2>También pidió</h2><p style="white-space:pre-line">{{ $a->dato('notas') }}</p><p class="muted" style="margin-top:8px;font-size:14px">Esto no se crea solo: hay que dejarlo a mano.</p></section>
      @endif
      @include('configurar._resumen', ['datos' => $d, 'alta' => $a])
    </div>

    <div class="lado">
      @if ($revisable)
        <form class="card" method="POST" action="{{ route('altas.crear', $a) }}" data-confirmar="¿Crear la clínica ya? Al terminar, los accesos le llegan a {{ $administrador['correo'] }}.">@csrf
          <h2>{{ $a->estado === 'error' ? 'Reintentar' : 'Crear la instancia' }}</h2>
          @if ($a->estado === 'error')
            <p class="flash error" style="margin:0 0 12px;white-space:pre-line">{{ $a->detalle }}</p>
            <p class="muted" style="font-size:14px">Sigue desde donde se quedó.</p>
          @endif
          <input type="hidden" name="huella" value="{{ $a->huella() }}">
          <label for="subdominio">Dirección de su clínica</label>
          <div class="sub"><input id="subdominio" name="subdominio" value="{{ old('subdominio', $sugerido) }}" maxlength="40" autocapitalize="none" spellcheck="false" @readonly($a->creando_at) required><span class="muted">.{{ config('clinea.altas.dominio') }}</span></div>
          <label class="marca"><input type="checkbox" name="con_whatsapp" value="1" @checked($a->con_whatsapp)> Conectar WhatsApp (recordatorios de citas)</label>
          <p class="muted" style="font-size:14px;margin-bottom:12px">Los accesos le llegan a <b>{{ $administrador['correo'] }}</b>, y a ti con el súper administrador a <b>{{ config('clinea.altas.super_admin') }}</b>.</p>
          <button class="btn btn-primary" style="width:100%" @disabled($pendientes)>{{ $a->estado === 'error' ? 'Reintentar' : 'Crear instancia' }}</button>
          @if ($pendientes)<p class="err">Al formulario le falta algo: mira los pasos marcados.</p>@endif
        </form>
      @elseif (in_array($a->estado, ['aprobada', 'creando'], true))
        <div class="card"><h2>{{ $a->estado === 'creando' ? 'Creando '.$a->dominio() : 'En cola' }}</h2>
          <p class="muted">{{ $a->estado === 'creando' ? 'Empezó '.$a->creando_at->locale('es')->diffForHumans().'. Suele tardar unos minutos.' : 'El servidor la toma en menos de un minuto.' }} Esta página se actualiza sola.</p>
          @if ($a->aprobada_at?->lt(now()->subMinutes(30)))<p class="err">Lleva más de media hora: revisa en el servidor /root/altas/atender.log</p>@endif
        </div>
      @elseif ($a->estado === 'lista')
        <div class="card acciones"><h2>Lista desde el {{ $a->lista_at->format('d/m/Y g:i a') }}</h2>
          <a class="btn btn-primary" href="https://{{ $a->dominio() }}" target="_blank" rel="noopener">Abrir {{ $a->dominio() }}</a>
          <p class="muted" style="font-size:14px">{{ $a->accesos_enviados_at ? 'Accesos enviados a '.$administrador['correo'].' el '.$a->accesos_enviados_at->format('d/m/Y g:i a').'.' : 'Los accesos no se pudieron enviar.' }}</p>
          @if ($a->accesos)
            <form method="POST" action="{{ route('altas.accesos', $a) }}" data-confirmar="¿Enviar otra vez los accesos a {{ $administrador['correo'] }}?">@csrf<button class="btn" style="width:100%">{{ $a->accesos_enviados_at ? 'Reenviar accesos' : 'Enviar accesos' }}</button></form>
            <p class="muted" style="font-size:13px">Las contraseñas se borran de aquí a los {{ config('clinea.altas.dias_accesos') }} días de enviadas.</p>
          @endif
        </div>
      @endif

      @if ($editable)
        <div class="card acciones">
          <h2>Enlace del doctor</h2>
          <p class="enlace" id="enlace">{{ $a->enlace() }}</p>
          <button type="button" class="btn {{ $a->estado === 'abierta' ? 'btn-primary' : '' }}" id="copiar">Copiar enlace</button>
          <a class="btn" target="_blank" rel="noopener noreferrer" href="{{ $a->suscripcion?->whatsapp ? $a->suscripcion->enlaceWhatsApp() : 'https://wa.me/' }}?text={{ rawurlencode($mensaje) }}">Mandar por WhatsApp</a>
          @if ($a->estado === 'abierta')<p class="muted" style="font-size:14px">{{ $a->vencida() ? 'Venció' : 'Vence' }} el {{ $a->vence_at->format('d/m/Y') }}. Quien lo tenga puede llenar el formulario: pásaselo solo al doctor.</p>@endif
          <form method="POST" action="{{ route('altas.enlace', $a) }}" data-confirmar="El enlace que ya tiene el doctor dejará de servir. ¿Generar uno nuevo?">@csrf<button class="btn" style="width:100%">Generar enlace nuevo</button></form>
          @if (in_array($a->estado, ['abierta', 'enviada'], true))
            <form method="POST" action="{{ route('altas.anular', $a) }}" data-confirmar="¿Anular este formulario? Su enlace dejará de abrir y no se creará la clínica.">@csrf<button class="btn btn-danger" style="width:100%">Anular formulario</button></form>
          @endif
        </div>
      @endif
    </div>
  </div>
</main>
@stack('script')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
  var b = document.getElementById('copiar');
  if (b) b.addEventListener('click', function () {
    navigator.clipboard.writeText(document.getElementById('enlace').textContent.trim()).then(function () {
      b.textContent = '✓ Copiado'; setTimeout(function () { b.textContent = 'Copiar enlace'; }, 2500);
    });
  });
})();
</script>
@endsection
