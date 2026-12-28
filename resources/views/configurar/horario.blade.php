@extends('configurar._marco')
@section('titulo', 'Horario y citas')
@php
  $v = fn ($k, $def = '') => old($k, $datos[$k] ?? $def);
  $horario = old('horario', $datos['horario']);
  $duracion = (string) $v('duracion', '30');
  $comunes = ['15', '20', '30', '45', '60'];
@endphp
@push('estilo')
<style>
.dia{display:grid;grid-template-columns:150px 1fr auto;gap:10px 14px;align-items:center;padding:12px 0;border-bottom:1px solid var(--line)}
.dia:last-of-type{border-bottom:none}
.campo .interruptor,.interruptor{display:flex;align-items:center;gap:12px;font-weight:700;margin:0;cursor:pointer;min-height:48px;font-size:17px}
.interruptor input{appearance:none;-webkit-appearance:none;flex:none;width:52px;height:30px;min-height:0;border-radius:20px;background:#B9BFC2;border:none;padding:0;position:relative;cursor:pointer;transition:background .15s}
.interruptor input::after{content:"";position:absolute;width:24px;height:24px;border-radius:50%;background:#fff;top:3px;left:3px;box-shadow:0 1px 3px rgba(0,0,0,.3);transition:left .15s}
.interruptor input:checked{background:var(--teal)}
.interruptor input:checked::after{left:25px}
.horas{display:flex;align-items:center;gap:8px}
.horas input{width:auto;flex:1;min-width:0;max-width:150px;font-variant-numeric:tabular-nums}
.cupos{color:var(--teal-deep);font-weight:700;font-size:15px;min-width:74px;text-align:right}
.cerrado{color:var(--muted)}
.dia .err{grid-column:1/-1;margin:0}
@media (max-width:620px){.dia{grid-template-columns:1fr auto}.dia .horas,.dia .cerrado{grid-column:1/-1;grid-row:2}.horas input{max-width:none;padding:12px 8px}}
</style>
@endpush
@section('contenido')
<h1>¿Cuándo atiendes?</h1>
<p class="intro">Con esto calculamos cuántas citas caben en tu agenda. Lo puedes cambiar cuando quieras dentro de Clinea.</p>
<form method="POST" action="{{ route('configurar.paso', [$token, 'horario']) }}" novalidate id="horario">
  <div class="ficha">
    <h2>¿Cuánto dura una cita?</h2>
    <p class="ayuda">En promedio, desde que entra un paciente hasta que puede entrar el siguiente.</p>
    <div class="opciones" role="radiogroup" aria-label="Duración de la cita">
      @foreach ($comunes as $m)
        <label class="opcion" style="flex-basis:84px"><input type="radio" name="_duracion" value="{{ $m }}" @checked($duracion === $m)><span>{{ $m === '60' ? '1 hora' : $m.' min' }}</span></label>
      @endforeach
      <label class="opcion" style="flex-basis:84px"><input type="radio" name="_duracion" value="otra" @checked(! in_array($duracion, $comunes, true))><span>Otra</span></label>
    </div>
    <x-campo nombre="duracion" etiqueta="¿Cuántos minutos?" :class="$errors->has('duracion') ? '' : 'otra-duracion'">
      <input id="duracion" name="duracion" type="number" inputmode="numeric" min="5" max="240" value="{{ $duracion }}" style="max-width:160px">
    </x-campo>
  </div>

  <div class="ficha">
    <h2>Días y horas de atención</h2>
    <p class="ayuda">Enciende los días que atiendes y escribe a qué hora abres y cierras.</p>
    @foreach (\App\Support\PasosAlta::DIAS as $i => $dia)
      <div class="dia campo" style="margin:0">
        <label class="interruptor"><input type="checkbox" name="horario[{{ $i }}][abierto]" value="1" @checked($horario[$i]['abierto'] ?? false)>{{ $dia }}</label>
        <div class="horas">
          <input type="time" name="horario[{{ $i }}][desde]" value="{{ $horario[$i]['desde'] ?? '' }}" aria-label="{{ $dia }}: abre a las">
          <span>a</span>
          <input type="time" name="horario[{{ $i }}][hasta]" value="{{ $horario[$i]['hasta'] ?? '' }}" aria-label="{{ $dia }}: cierra a las">
        </div>
        <span class="cerrado" hidden>Cerrado</span>
        <span class="cupos" aria-live="polite"></span>
        @error("horario.{$i}")<p class="err" role="alert">{{ $message }}</p>@enderror
      </div>
    @endforeach
    @error('horario')<p class="err" role="alert">{{ $message }}</p>@enderror
    <button type="button" class="btn" id="copiar" style="margin-top:14px">Usar las horas del primer día en todos</button>
  </div>

  <div class="ficha">
    <label class="interruptor"><input type="checkbox" name="pausa" value="1" @checked($v('pausa', false))>Cierro al mediodía</label>
    <p class="ayuda">Enciéndelo si no das citas a la hora de almuerzo.</p>
    <div id="pausa" class="campo {{ $errors->has('pausa_desde') || $errors->has('pausa_hasta') ? 'con-error' : '' }}">
      <div class="horas">
        <input type="time" name="pausa_desde" value="{{ $v('pausa_desde') }}" aria-label="Cierra al mediodía a las">
        <span>a</span>
        <input type="time" name="pausa_hasta" value="{{ $v('pausa_hasta') }}" aria-label="Vuelve a abrir a las">
      </div>
      @foreach (['pausa_desde', 'pausa_hasta'] as $k)@error($k)<p class="err" role="alert">{{ $message }}</p>@enderror @endforeach
    </div>
  </div>
  @include('configurar._pie')
</form>
@endsection
@push('script')
<script nonce="{{ Vite::cspNonce() }}">
(function () {
  var f = document.getElementById('horario'), dias = [].slice.call(f.querySelectorAll('.dia'));
  var min = function (h) { var p = (h || '').split(':'); return p.length > 1 ? p[0] * 60 + +p[1] : NaN; };
  var caben = function (de, a, dur) { return a > de ? Math.floor((a - de) / dur) : 0; };
  function pintar() {
    var elegida = f.querySelector('[name=_duracion]:checked'), otra = f.querySelector('.otra-duracion');
    if (elegida && elegida.value !== 'otra') f.duracion.value = elegida.value;
    if (otra) otra.hidden = !!elegida && elegida.value !== 'otra';
    var dur = +f.duracion.value, pausa = f.pausa.checked, pd = min(f.pausa_desde.value), ph = min(f.pausa_hasta.value);
    document.getElementById('pausa').hidden = !pausa;
    dias.forEach(function (d) {
      var abierto = d.querySelector('[type=checkbox]').checked, h = d.querySelectorAll('[type=time]');
      d.querySelector('.horas').hidden = !abierto;
      d.querySelector('.cerrado').hidden = abierto;
      var de = min(h[0].value), a = min(h[1].value), n = 0;
      if (abierto && dur >= 5 && a > de) {
        n = pausa && ph > pd ? caben(de, Math.min(a, pd), dur) + caben(Math.max(de, ph), a, dur) : caben(de, a, dur);
      }
      d.querySelector('.cupos').textContent = abierto && n ? n + (n === 1 ? ' cita' : ' citas') : '';
    });
  }
  f.addEventListener('input', pintar);
  f.addEventListener('change', pintar);
  document.getElementById('copiar').addEventListener('click', function () {
    var abiertos = dias.filter(function (d) { return d.querySelector('[type=checkbox]').checked; });
    if (!abiertos.length) return;
    var modelo = abiertos[0].querySelectorAll('[type=time]');
    abiertos.forEach(function (d) { d.querySelectorAll('[type=time]').forEach(function (h, i) { h.value = modelo[i].value; }); });
    pintar();
  });
  pintar();
})();
</script>
@endpush
