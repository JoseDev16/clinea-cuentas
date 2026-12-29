@extends('configurar._marco', ['ancho' => 1080])
@section('titulo', 'Logo y receta')
@php
  use App\Support\Recetas;
  $v = fn ($k, $def = '') => old($k, $datos[$k] ?? $def);
  $logoUrl = $alta->logo ? route('configurar.logo', $token).'?v='.substr(md5($alta->logo), 0, 6) : null;
  $elegidos = $v('colores') ?: (isset($datos['logo_principal']) ? 'logo' : 'verde-azulado');
  $muestras = Recetas::muestras()['paletas'];
@endphp
@push('estilo')
<style>
.logo-fila{display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.logo-caja{width:190px;height:120px;border:2px dashed #C9CDC9;border-radius:14px;display:flex;align-items:center;justify-content:center;background:#FBFAF7;color:var(--muted);font-size:15px;text-align:center;padding:10px}
.logo-caja.lleno{border-style:solid;background:#fff}
.logo-caja img{max-width:100%;max-height:100%}
.logo-botones{display:flex;gap:10px;flex-wrap:wrap}
.archivo{position:relative;overflow:hidden}
.archivo input{position:absolute;inset:0;opacity:0;cursor:pointer;height:100%}
.archivo:focus-within{outline:3px solid var(--amber);outline-offset:2px}
.paletas{display:grid;grid-template-columns:repeat(auto-fill,minmax(150px,1fr));gap:10px}
.paletas .opcion span{flex-direction:column;font-size:15px;padding:12px 8px;gap:7px}
.paletas .opcion input:checked+span::before{position:absolute;top:13px;left:14px;color:#fff;z-index:1}
.paletas i{display:flex;width:100%;height:26px;border-radius:7px;overflow:hidden;box-shadow:inset 0 0 0 1px rgba(35,40,46,.12)}
@media (max-width:620px){.paletas{grid-template-columns:repeat(2,1fr)}}
.paletas b{flex:1}.paletas b:first-child{flex:2}
.propios{display:flex;gap:18px;flex-wrap:wrap;margin-top:16px}
.propios input[type=color]{width:120px;padding:5px;cursor:pointer}
.modelos{display:grid;grid-template-columns:repeat(3,1fr);gap:18px}
.modelos>div{display:flex;flex-direction:column}
.modelo{flex:1;display:block;position:relative;margin:0;cursor:pointer;border:2px solid var(--line);border-radius:16px;padding:14px;background:#FBFAF7}
.modelo>input{position:absolute;opacity:0;width:1px;height:1px;min-height:0}
.modelo:has(input:checked){border-color:var(--teal);background:var(--teal-soft);box-shadow:0 0 0 2px var(--teal)}
.modelo:has(input:focus-visible){outline:3px solid var(--amber);outline-offset:3px}
.modelo strong{display:block;font-size:18px;margin-top:12px}
.modelo input:checked~strong::before{content:"✓ ";color:var(--teal-deep)}
.modelo .nota{display:block;font-weight:400;color:#4A535B;font-size:15px}
.ver{margin-top:10px;width:100%}
dialog{border:none;border-radius:18px;padding:16px;width:min(720px,96vw);max-height:94vh;margin:auto;background:var(--paper)}
dialog::backdrop{background:rgba(35,40,46,.6)}
dialog .btn{width:100%;margin-top:14px;position:sticky;bottom:0}
@media (max-width:820px){.modelos{grid-template-columns:1fr;max-width:420px;margin:0 auto}}
</style>
@endpush
@section('contenido')
<h1>Tu logo y tu receta</h1>
<p class="intro">Escoge cómo quieres que salga impresa. Lo que ves aquí es tu receta con tus datos.</p>
<form method="POST" action="{{ route('configurar.paso', [$token, 'receta']) }}" novalidate id="receta" data-logo="{{ route('configurar.logo', $token) }}">
  <div class="ficha campo" style="margin-top:0">
    <h2>1. Tu logo <span class="opcional" style="font-size:16px">(opcional)</span></h2>
    <p class="ayuda">Una imagen PNG o JPG, de preferencia con fondo blanco. Si no tienes, tu receta sale con el nombre de tu clínica.</p>
    <div class="logo-fila">
      <div class="logo-caja {{ $logoUrl ? 'lleno' : '' }}" id="caja">@if ($logoUrl)<img src="{{ $logoUrl }}" alt="Tu logo">@else Aquí verás tu logo @endif</div>
      <div class="logo-botones">
        <span class="btn archivo"><span id="texto-logo">{{ $logoUrl ? 'Cambiar logo' : 'Subir mi logo' }}</span><input type="file" id="archivo" accept="image/png,image/jpeg,image/webp" aria-label="Subir mi logo"></span>
        <button type="button" class="btn" id="quitar" @if (! $logoUrl) hidden @endif>Quitar</button>
      </div>
    </div>
    <p class="err" id="error-logo" role="alert" hidden></p>
  </div>

  <div class="ficha {{ $errors->has('colores') ? 'con-error campo' : '' }}">
    <h2>2. Los colores</h2>
    <p class="ayuda">Al subir tu logo tomamos sus colores. También puedes escoger otros.</p>
    <div class="paletas" role="radiogroup" aria-label="Colores de la receta">
      <label class="opcion" id="op-logo" @if (! isset($datos['logo_principal'])) hidden @endif>
        <input type="radio" name="colores" value="logo" @checked($elegidos === 'logo')
          data-principal="{{ $datos['logo_principal'] ?? '' }}" data-acento="{{ $datos['logo_acento'] ?? '' }}">
        <span><i><b style="background:{{ $datos['logo_principal'] ?? '#fff' }}"></b><b style="background:{{ $datos['logo_acento'] ?? '#fff' }}"></b></i>Los de mi logo</span>
      </label>
      @foreach (Recetas::PALETAS as $clave => $p)
        <label class="opcion"><input type="radio" name="colores" value="{{ $clave }}" @checked($elegidos === $clave)>
          <span><i><b style="background:{{ $muestras[$clave]['pri'] }}"></b><b style="background:{{ $muestras[$clave]['acc'] }}"></b></i>{{ $p['nombre'] }}</span></label>
      @endforeach
      <label class="opcion"><input type="radio" name="colores" value="propios" @checked($elegidos === 'propios')>
        <span><i><b style="background:conic-gradient(#C6462E,#E8A23D,#2E9E62,#1F7A8C,#6B4FA0,#C6462E)"></b></i>Escoger yo</span></label>
    </div>
    <div class="propios" data-si="colores=propios">
      <div><label class="rotulo" for="principal">Color principal</label><input type="color" id="principal" name="principal" value="{{ $v('principal') ?: ($datos['logo_principal'] ?? '#1F7A8C') }}"></div>
      <div><label class="rotulo" for="acento">Color de detalle</label><input type="color" id="acento" name="acento" value="{{ $v('acento') ?: ($datos['logo_acento'] ?? '#E8A23D') }}"></div>
    </div>
    @error('colores')<p class="err" role="alert">{{ $message }}</p>@enderror
  </div>

  <div class="ficha">
    <h2>3. El modelo</h2>
    <p class="ayuda">Toca el que más te guste. El paciente y los medicamentos son de ejemplo.</p>
    <div class="modelos" role="radiogroup" aria-label="Modelo de receta">
      @foreach (Recetas::DISENOS as $clave => $m)
        <div>
          <label class="modelo">
            <input type="radio" name="diseno" value="{{ $clave }}" @checked($v('diseno', 'clasico') === $clave)>
            <div class="papel" data-diseno="{{ $clave }}" aria-hidden="true"></div>
            <strong>{{ $m['nombre'] }}</strong>
            <span class="nota">{{ $m['nota'] }}</span>
          </label>
          <button type="button" class="btn ver" data-ver="{{ $clave }}">Ver en grande</button>
        </div>
      @endforeach
    </div>
    @error('diseno')<p class="err" role="alert">{{ $message }}</p>@enderror
  </div>
  @include('configurar._pie')
</form>
<dialog id="grande" aria-label="Receta en grande"><div class="papel" data-diseno="clasico"></div><button type="button" class="btn btn-primary">Cerrar</button></dialog>
@endsection
@push('script')
@include('configurar._muestras')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
  var f = document.getElementById('receta'), logo = @json($logoUrl), $ = function (id) { return document.getElementById(id); };
  var opLogo = $('op-logo'), radioLogo = opLogo.querySelector('input'), error = $('error-logo');

  function colores() {
    var c = f.querySelector('[name=colores]:checked');
    if (!c) return Muestras.paletas['verde-azulado'];
    if (c.value === 'propios') return Muestras.armar(f.principal.value, f.acento.value);
    if (c.value === 'logo') return Muestras.armar(c.dataset.principal, c.dataset.acento);
    return Muestras.paletas[c.value];
  }
  function pintar() { Muestras.pintar({ colores: colores(), logo: logo }); }
  f.addEventListener('input', pintar);
  f.addEventListener('change', pintar);
  pintar();

  // Se reduce aquí mismo: una foto del teléfono pesa varios megas y el logo no los necesita.
  function reducir(archivo) {
    return createImageBitmap(archivo).then(function (img) {
      function intento(lado) {
        var k = Math.min(1, lado / Math.max(img.width, img.height)), c = document.createElement('canvas');
        c.width = Math.max(1, Math.round(img.width * k)); c.height = Math.max(1, Math.round(img.height * k));
        c.getContext('2d').drawImage(img, 0, 0, c.width, c.height);
        return new Promise(function (ok) { c.toBlob(ok, 'image/png'); }).then(function (b) {
          return b && b.size > 900000 && lado > 300 ? intento(lado * 0.75) : b;
        });
      }
      return intento(800);
    });
  }
  function fallo(texto) { error.textContent = texto; error.hidden = !texto; }

  $('archivo').addEventListener('change', function () {
    var archivo = this.files[0]; this.value = '';
    if (!archivo) return;
    fallo(''); $('texto-logo').textContent = 'Subiendo…';
    reducir(archivo).catch(function () { throw 'No pudimos leer esa imagen. Prueba con una foto o un archivo PNG o JPG.'; })
      .then(function (blob) {
        var d = new FormData(); d.append('logo', blob, 'logo.png');
        return fetch(f.dataset.logo, { method: 'POST', body: d, headers: { Accept: 'application/json' } });
      })
      .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { if (!r.ok) throw j.error || 'No se pudo subir. Revisa tu internet y prueba otra vez.'; return j; }); })
      .then(function (j) {
        logo = j.url;
        $('caja').className = 'logo-caja lleno'; $('caja').innerHTML = '<img alt="Tu logo">'; $('caja').firstChild.src = logo;
        $('quitar').hidden = false; $('texto-logo').textContent = 'Cambiar logo';
        opLogo.hidden = !j.principal;
        if (j.principal) {
          radioLogo.dataset.principal = f.principal.value = j.principal; radioLogo.dataset.acento = f.acento.value = j.acento;
          var b = opLogo.querySelectorAll('b'); b[0].style.background = j.principal; b[1].style.background = j.acento;
          radioLogo.checked = true;
          radioLogo.dispatchEvent(new Event('change', { bubbles: true }));
        }
        pintar();
      })
      .catch(function (e) { $('texto-logo').textContent = logo ? 'Cambiar logo' : 'Subir mi logo'; fallo(typeof e === 'string' ? e : 'No se pudo subir. Revisa tu internet y prueba otra vez.'); });
  });

  $('quitar').addEventListener('click', function () {
    fetch(f.dataset.logo, { method: 'DELETE', headers: { Accept: 'application/json' } }).then(function (r) {
      if (!r.ok) return fallo('No se pudo quitar. Prueba otra vez.');
      logo = null; $('caja').className = 'logo-caja'; $('caja').textContent = 'Aquí verás tu logo';
      $('quitar').hidden = true; $('texto-logo').textContent = 'Subir mi logo'; opLogo.hidden = true;
      if (radioLogo.checked) { f.querySelector('[name=colores][value=verde-azulado]').checked = true; }
      pintar();
    });
  });

  var grande = $('grande');
  f.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ver]');
    if (!b) return;
    grande.querySelector('.papel').dataset.diseno = b.dataset.ver;
    grande.showModal(); pintar();
  });
  grande.addEventListener('click', function (e) { if (e.target === grande || e.target.closest('button')) grande.close(); });
})();
</script>
@endpush
