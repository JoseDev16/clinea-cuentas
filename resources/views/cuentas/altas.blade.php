@extends('layouts.base')
@section('titulo', 'Instancias')
@push('head')
<style>
.nuevo summary{cursor:pointer;font-weight:700;font-size:16px;min-height:32px;display:flex;align-items:center}
.nuevo form{display:grid;grid-template-columns:minmax(200px,280px) auto auto;justify-content:start;gap:14px 20px;align-items:end;margin-top:6px}
.marca{display:flex;align-items:center;gap:9px;min-height:44px;margin:0}
.marca input{width:20px;height:20px;min-height:0}
table{width:100%;border-collapse:collapse;background:#fff;border:1px solid var(--line);border-radius:16px;overflow:hidden;margin-top:18px}
th,td{text-align:left;padding:12px 14px;border-bottom:1px solid var(--line);vertical-align:top}
th{font-size:12px;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);background:#FBFAF7}
tr:last-child td{border-bottom:none}
td a.fila{color:var(--teal);font-weight:700}
.accion{text-align:right;white-space:nowrap}
@media (max-width:760px){.nuevo form{grid-template-columns:1fr}table,tbody,tr,td{display:block}thead{display:none}tr{border-bottom:1px solid var(--line)}td{border:none;padding:6px 14px}td:first-child{padding-top:14px}td:last-child{padding-bottom:14px}.accion{text-align:left}.accion .btn{width:100%}}
</style>
@endpush
@section('cuerpo')
@include('cuentas._top')
<main class="wrap" style="padding-bottom:48px">
  <h1>Instancias</h1>
  <p class="muted" style="margin-bottom:16px">El doctor llena su formulario, tú lo revisas y el servidor crea su clínica. A quien paga por Wompi le llega solo en su bienvenida.</p>

  <details class="card nuevo" @if ($errors->any() || $altas->isEmpty()) open @endif>
    <summary>+ Nuevo formulario de instancia</summary>
    <p class="muted" style="font-size:15px">Genera el enlace y pásaselo al doctor: su nombre, su clínica y todo lo demás lo escribe él o ella.</p>
    <form method="POST" action="{{ route('altas.store') }}">@csrf
      <div><label for="pais">País</label><select id="pais" name="pais"><option value="">Que lo escoja</option>@foreach (config('clinea.altas.paises') as $k => $p)<option value="{{ $k }}" @selected(old('pais') === $k)>{{ config("clinea.paises.{$k}") }}</option>@endforeach</select></div>
      <label class="marca" title="Recordatorios y confirmación de citas por WhatsApp"><input type="checkbox" name="con_whatsapp" value="1" @checked(old('con_whatsapp'))> Con WhatsApp</label>
      <button class="btn btn-primary">Generar enlace</button>
    </form>
  </details>

  @if ($altas->isNotEmpty())
    <table>
      <thead><tr><th>Clínica</th><th>Dirección</th><th>Estado</th><th>Movimiento</th><th></th></tr></thead>
      <tbody>
      @foreach ($altas as $a)
        <tr>
          @php($doctor = trim($a->dato('tratamiento').' '.$a->dato('doctor')))
          <td><a class="fila" href="{{ route('altas.show', $a) }}">{{ $a->nombre() }}</a><br><small class="muted">{{ $doctor ? $doctor.' · ' : '' }}{{ config('clinea.paises.'.$a->dato('pais'), 'Sin país') }}{{ $a->con_whatsapp ? ' · WhatsApp' : '' }}{{ $a->suscripcion_id ? ' · Pagó por Wompi' : '' }}</small></td>
          <td>{{ $a->dominio() ?? '—' }}</td>
          <td><span class="badge a-{{ $a->estado }}">{{ $a->vencida() ? 'Enlace vencido' : $a->etiquetaEstado() }}</span></td>
          <td><small class="muted">{{ $a->updated_at->locale('es')->diffForHumans() }}</small></td>
          <td class="accion"><a class="btn {{ $a->estado === 'enviada' ? 'btn-primary' : '' }}" href="{{ route('altas.show', $a) }}">{{ match ($a->estado) {
            'enviada' => 'Revisar y crear', 'error' => 'Ver qué pasó', 'abierta' => 'Ver enlace', default => 'Ver',
          } }}</a></td>
        </tr>
      @endforeach
      </tbody>
    </table>
    <div style="margin-top:14px">{{ $altas->links('cuentas._paginas') }}</div>
  @endif
</main>
@endsection
