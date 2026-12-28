{{--
  Dibuja recetas de muestra con NUESTRAS plantillas (ver App\Support\Recetas) en
  cada <div class="papel" data-diseno="…">. Los colores son variables de CSS y
  los datos del consultorio se rellenan como texto, nunca como HTML.

  Espera $datos y $logoUrl. Deja window.Muestras.pintar({colores, logo}).
--}}
@php
  $d = $datos;
  $pais = config('clinea.altas.paises.'.($d['pais'] ?? 'SV'));
  $especialidad = \App\Support\PasosAlta::especialidad($d);
  $muestra = [
    'clinica' => $d['clinica'] ?? '' ?: 'Tu clínica',
    'doctor' => trim(($d['tratamiento'] ?? '').' '.($d['doctor'] ?? '')) ?: 'Tu nombre',
    'descripcion' => ($d['descripcion'] ?? '') ?: ($especialidad ?: 'Tu especialidad'),
    'junta' => \App\Support\PasosAlta::junta($d),
    'telefono' => $d['telefono'] ?? '',
    'correo' => $d['correo'] ?? '',
    'direccion' => $d['direccion'] ?? '',
  ];
@endphp
<style>
@foreach (['Regular' => 400, 'Medium' => 500, 'SemiBold' => 600, 'Bold' => 700] as $peso => $n)
@font-face{font-family:'Poppins';font-weight:{{ $n }};font-display:swap;src:url("{{ route('configurar.fuente', $peso) }}") format('truetype')}
@endforeach
.papel{display:block;position:relative;width:100%;aspect-ratio:816/1056;background:#fff;overflow:hidden;border-radius:6px;box-shadow:0 1px 3px rgba(35,40,46,.18),0 8px 20px rgba(35,40,46,.12)}
</style>
<script type="application/json" id="muestras">@json(\App\Support\Recetas::muestras() + ['datos' => $muestra, 'icono' => 'data:image/png;base64,'.base64_encode(file_get_contents(resource_path('marca/clinea-logo.png')))])</script>
<script nonce="{{ Vite::cspNonce() }}">
window.Muestras = (function () {
  var M = JSON.parse(document.getElementById('muestras').textContent);

  // Igual que PaletaDesdeLogo::armar(): de dos colores salen todos los de la receta.
  function rgb(h) { return [1, 3, 5].map(function (i) { return parseInt(h.substr(i, 2), 16); }); }
  function hex(c) { return '#' + c.map(function (x) { return ('0' + x.toString(16)).slice(-2); }).join('').toUpperCase(); }
  function mezclar(a, b, k) { return a.map(function (x, i) { return Math.round(x + (b[i] - x) * k); }); }
  function contraste(c) {
    var l = c.map(function (x) { x /= 255; return x <= 0.03928 ? x / 12.92 : Math.pow((x + 0.055) / 1.055, 2.4); });
    return 1.05 / (0.2126 * l[0] + 0.7152 * l[1] + 0.0722 * l[2] + 0.05);
  }
  function armar(principal, acento) {
    var p = rgb(principal);
    for (var i = 0; i < 20 && contraste(p) < 4.5; i++) p = mezclar(p, [0, 0, 0], 0.08);
    var tint = hex(mezclar(p, [255, 255, 255], 0.88));
    return { pri: hex(p), deep: hex(mezclar(p, [0, 0, 0], 0.25)), acc: acento.toUpperCase(), tint: tint, suave: tint,
      ink: '#23282E', muted: '#6B7680', alert: '#C6462E', alertbg: '#FBEAE6' };
  }

  function dibujar(el, logo) {
    var v = M.disenos[el.dataset.diseno][logo ? 'con_logo' : 'sin_logo'];
    var raiz = el.shadowRoot || el.attachShadow({ mode: 'open' });
    raiz.innerHTML = '<style>.hoja{position:absolute;left:0;top:0;width:816px;height:1056px;overflow:hidden;transform-origin:0 0;text-align:left}'
      + '.area{position:relative;margin-top:' + v.arriba + 'px!important;height:' + (1056 - v.arriba - v.abajo) + 'px}'
      + v.css + 'img{object-fit:contain}[data-m=logo]{mix-blend-mode:multiply}</style><div class="hoja"><div class="area">' + v.html + '</div></div>';
    raiz.querySelectorAll('span[data-m]').forEach(function (s) { s.textContent = M.datos[s.dataset.m] || ''; });
    raiz.querySelectorAll('img[data-m]').forEach(function (i) { i.src = i.dataset.m === 'logo' ? logo : M.icono; });
    escalar(el);
  }
  function escalar(el) {
    var hoja = el.shadowRoot && el.shadowRoot.querySelector('.hoja');
    if (hoja && el.clientWidth) hoja.style.transform = 'scale(' + el.clientWidth / 816 + ')';
  }
  var ojo = new ResizeObserver(function (es) { es.forEach(function (e) { escalar(e.target); }); });

  return {
    paletas: M.paletas,
    armar: armar,
    pintar: function (o) {
      document.querySelectorAll('.papel[data-diseno]').forEach(function (el) {
        if (el.dataset.dibujado !== el.dataset.diseno + (o.logo || '')) {
          dibujar(el, o.logo);
          el.dataset.dibujado = el.dataset.diseno + (o.logo || '');
          ojo.observe(el);
        }
        for (var k in o.colores) el.style.setProperty('--' + k, o.colores[k]);
      });
    }
  };
})();
</script>
