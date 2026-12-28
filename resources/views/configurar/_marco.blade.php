@extends('layouts.base')
@push('head')
{{-- La dirección lleva la clave del doctor: que no viaje a ningún otro sitio. --}}
<meta name="referrer" content="no-referrer">
<style>
body{font-size:17px;padding-bottom:40px}
.marco{max-width:{{ $ancho ?? 720 }}px;margin:0 auto;padding:0 16px}
.top .marco{display:flex;align-items:center;justify-content:space-between;height:62px;gap:12px}
.top a.ayudar{font-weight:600;font-size:15px;text-decoration:none;display:inline-flex;align-items:center;min-height:44px}
h1{font-size:28px;line-height:1.25;margin:22px 0 6px}
.intro{color:var(--muted);margin-bottom:20px}
.ficha{background:#fff;border:1px solid var(--line);border-radius:18px;padding:24px;box-shadow:0 1px 2px rgba(35,40,46,.05),0 10px 26px rgba(35,40,46,.06);margin-bottom:18px}
.ficha h2{font-size:20px;margin-bottom:4px}
.ficha h2+.ayuda{margin:0 0 14px}
.campo{margin-top:20px}
.ficha>.campo:first-child{margin-top:0}
.campo label,.rotulo{font-size:16px;font-weight:700;margin:0 0 7px;display:block}
.opcional{font-weight:500;color:var(--muted)}
input,textarea,select{min-height:52px;border-radius:12px;border:1.5px solid #C9CDC9;padding:12px 14px;font-size:17px;color:var(--ink)}
input:focus-visible,textarea:focus-visible,select:focus-visible,button:focus-visible,a:focus-visible,summary:focus-visible{outline:3px solid var(--amber);outline-offset:2px;border-color:var(--teal)}
.ayuda{color:var(--muted);font-size:15px;margin-top:6px}
.err{font-size:15px;font-weight:600;margin-top:7px;color:#A8330A}
.err::before{content:"⚠ "}
.con-error input,.con-error select{border-color:#C2410C;background:#FFF8F5}
.btn{min-height:52px;font-size:17px;padding:12px 24px;border-radius:14px}
.btn-primary{box-shadow:0 2px 0 var(--teal-deep)}
.btn-primary:active{transform:translateY(2px);box-shadow:none}
.pie-paso{display:flex;gap:12px;justify-content:space-between;align-items:center;margin-top:22px;flex-wrap:wrap}
.pie-paso .btn-primary{flex:1;max-width:340px;margin-left:auto}
.guardado{color:var(--muted);font-size:15px;text-align:center;margin-top:18px}
/* Pestañas como las de un archivero: se ve dónde va y qué falta */
.pestanas{list-style:none;display:flex;gap:5px;margin-top:18px;border-bottom:3px solid var(--teal);overflow-x:auto;scrollbar-width:none}
.pestanas::-webkit-scrollbar{display:none}
.pestanas a,.pestanas span{display:block;padding:9px 9px;border-radius:11px 11px 0 0;background:#ECE7DC;color:#4A535B;font-size:15px;font-weight:600;text-decoration:none;white-space:nowrap}
.pestanas .hecho{background:#DDEDE6;color:#1F6B43}
.pestanas .actual{background:var(--teal);color:#fff}
/* Opciones grandes que se tocan (país, sí/no, duración…) */
.opciones{display:flex;flex-wrap:wrap;gap:10px}
.opcion{position:relative;flex:1 1 130px;margin:0!important;cursor:pointer}
.opcion input{position:absolute;opacity:0;inset:0;width:100%;height:100%;min-height:0;cursor:pointer}
.opcion span{display:flex;align-items:center;justify-content:center;gap:8px;min-height:56px;padding:10px 14px;border:1.5px solid #C9CDC9;border-radius:14px;background:#fff;font-weight:600;text-align:center;box-shadow:0 2px 0 rgba(35,40,46,.08)}
.opcion input:checked+span{border-color:var(--teal);background:var(--teal-soft);color:var(--teal-deep);box-shadow:inset 0 0 0 1.5px var(--teal)}
.opcion input:checked+span::before{content:"✓";font-weight:800}
.opcion input:focus-visible+span{outline:3px solid var(--amber);outline-offset:2px}
.dos{display:grid;grid-template-columns:1fr 1fr;gap:0 16px}
[hidden]{display:none!important}
@media (max-width:620px){.dos{grid-template-columns:1fr}.ficha{padding:18px 16px}h1{font-size:24px}.pie-paso{flex-direction:column-reverse;align-items:stretch}.pie-paso .btn-primary{max-width:none;width:100%}.pestanas span,.pestanas a{padding:8px 11px;font-size:14px}}
@media (prefers-reduced-motion:reduce){*{transition:none!important;scroll-behavior:auto!important}}
</style>
@stack('estilo')
@endpush
@section('cuerpo')
<header class="top"><div class="marco">
  <span class="logo">Clin<span>ea</span></span>
  <a class="ayudar" href="{{ $ayuda }}" target="_blank" rel="noopener noreferrer">¿Dudas? Escríbenos</a>
</div></header>
<main class="marco">
  @isset($paso)
    <nav aria-label="Pasos">
      <ol class="pestanas">
        @foreach ([...\App\Support\PasosAlta::PASOS, 'revisar' => 'Revisar'] as $clave => $nombre)
          @php
            $hecho = $clave !== 'revisar' && ! in_array($clave, $pendientes, true);
            $abre = $hecho || $clave === ($pendientes[0] ?? 'revisar');
          @endphp
          <li>
            @if ($clave === $paso)<span class="actual" aria-current="step">{{ $nombre }}</span>
            @elseif ($abre)<a class="{{ $hecho ? 'hecho' : '' }}" href="{{ route('configurar.paso', [$token, $clave]) }}">{{ $hecho ? '✓ ' : '' }}{{ $nombre }}</a>
            @else<span>{{ $nombre }}</span>@endif
          </li>
        @endforeach
      </ol>
    </nav>
  @endisset
  @yield('contenido')
</main>
<script nonce="{{ Vite::cspNonce() }}">
// Si algo quedó mal escrito, se lleva al doctor directo ahí.
(function () {
  var error = document.querySelector('.err:not([hidden])');
  if (error) {
    error.scrollIntoView({ block: 'center' });
    var campo = error.closest('.campo'), control = campo && campo.querySelector('input,select,textarea');
    if (control) control.focus({ preventScroll: true });
  }
  var actual = document.querySelector('.pestanas .actual');
  if (actual) actual.parentNode.parentNode.scrollLeft = actual.offsetLeft - 40;
  // Lo que solo aplica a una respuesta: <div data-si="campo=valor">
  function mostrar() {
    document.querySelectorAll('[data-si]').forEach(function (e) {
      var p = e.dataset.si.split('='), c = document.querySelector('[name="' + p[0] + '"]:checked') || document.querySelector('select[name="' + p[0] + '"]');
      e.hidden = !c || c.value !== p[1];
    });
  }
  document.addEventListener('change', mostrar);
  mostrar();
})();
</script>
@stack('script')
@endsection
