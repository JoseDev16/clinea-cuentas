<header class="top">
  <div class="wrap">
    <a class="logo" href="{{ route('cuentas.index') }}">Clin<span>ea</span> <span class="muted" style="font-weight:600;font-size:15px;margin-left:8px">· cuentas</span></a>
    <nav style="display:flex;align-items:center;gap:8px">
      <a class="btn {{ request()->routeIs('cuentas.index', 'cuentas.show') ? 'btn-primary' : '' }}" href="{{ route('cuentas.index') }}">Suscripciones</a>
      @php $porRevisar = \App\Models\Alta::whereIn('estado', ['enviada', 'error'])->count(); @endphp
      <a class="btn {{ request()->routeIs('altas.*') ? 'btn-primary' : '' }}" href="{{ route('altas.index') }}">Instancias @if ($porRevisar)<span class="badge b-instancia" title="Por revisar">{{ $porRevisar }}</span>@endif</a>
      <a class="btn {{ request()->routeIs('cuentas.demos') ? 'btn-primary' : '' }}" href="{{ route('cuentas.demos') }}">Demos</a>
      <form method="POST" action="{{ route('logout') }}">@csrf<button class="btn">Salir</button></form>
    </nav>
  </div>
</header>
<div class="wrap">
  @if (session('ok'))<div class="flash ok">{{ session('ok') }}</div>@endif
  @if (session('error'))<div class="flash error">{{ session('error') }}</div>@endif
</div>
