@if ($interno)
Quedó lista {{ $alta->nombre() }}: {{ $url }}
Los accesos de su clínica se mandaron a {{ $administrador['correo'] }}. El del súper administrador va solo en este correo.
@else
¡Hola, {{ $administrador['nombre'] }}! {{ $alta->nombre() }} ya está lista en {{ $marca }}.

Entra aquí: {{ $url }}
@endif

@foreach ($accesos as $a)
{{ mb_strtoupper($a['rol']) }}: {!! $a['nombre'] !!}
Correo: {!! $a['correo'] !!}
Contraseña: {!! $a['clave'] !!}

@endforeach
@if ($interno)
@if ($alta->dato('notas'))
También pidió (hay que dejarlo a mano): {!! $alta->dato('notas') !!}
@endif
Queda a mano: servicios y precios, y facturación electrónica si la contrató.
@else
Dale a cada persona solo su usuario, y pídele que cambie su contraseña al entrar: {{ $url }}/settings/security

¿Alguna duda? Escríbenos por WhatsApp al {{ $whatsappVisible }} ({{ $whatsappUrl }}) o responde a este correo.

El equipo de {{ $marca }}
{{ $marca }} · por FSTUDIOS · {{ $direccion }} · clinea.app
@endif
