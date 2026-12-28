<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light only">
<title>Tus accesos a {{ $marca }}</title>
<style>
  @media (max-width:620px){
    .contenedor{width:100% !important}
    .pad{padding-left:22px !important;padding-right:22px !important}
    .titulo{font-size:25px !important;line-height:32px !important}
  }
</style>
</head>
<body style="margin:0;padding:0;background:#F7F4EE;-webkit-text-size-adjust:100%">
@php
  $f = "font-family:'Plus Jakarta Sans','Segoe UI',Roboto,Helvetica,Arial,sans-serif";
  $mono = "font-family:'SFMono-Regular',Consolas,'Liberation Mono',Menlo,monospace";
  $logo = resource_path('marca/clinea-logo.png');
  $logo = isset($message) ? $message->embed($logo) : 'data:image/png;base64,'.base64_encode(file_get_contents($logo));
@endphp
<div style="display:none;max-height:0;overflow:hidden;opacity:0">{{ $interno ? 'Accesos de la clínica y el súper administrador.' : 'La dirección de tu clínica y los usuarios para entrar.' }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:#F7F4EE">
<tr><td align="center" style="padding:28px 12px 40px">
  <table role="presentation" class="contenedor" width="600" cellpadding="0" cellspacing="0" border="0" style="width:600px;max-width:600px">
    <tr><td align="left" style="padding:0 8px 18px">
      <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr>
        <td style="padding-right:10px"><img src="{{ $logo }}" width="40" height="40" alt="" style="display:block;border:0;border-radius:10px"></td>
        <td style="{{ $f }};font-size:22px;font-weight:800;color:#23282E;letter-spacing:-.3px">Clin<span style="color:#1F7A8C">ea</span></td>
      </tr></table>
    </td></tr>

    <tr><td style="background:#FFFFFF;border-radius:20px;border:1px solid #E8E4DA;overflow:hidden">
      <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
        <tr><td style="height:6px;line-height:6px;font-size:0;background:#1F7A8C">&nbsp;</td></tr>
        <tr><td class="pad" style="padding:34px 40px 26px;background:#E1F1F2">
          <p style="margin:0 0 10px;{{ $f }};font-size:13px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#155E6B">{{ $interno ? 'Instancia creada' : 'Tu clínica está lista' }}</p>
          @if ($interno)
          <h1 class="titulo" style="margin:0 0 12px;{{ $f }};font-size:27px;line-height:34px;font-weight:800;color:#23282E">{{ $alta->nombre() }}</h1>
          <p style="margin:0;{{ $f }};font-size:16px;line-height:25px;color:#3A434C">Los accesos de su clínica se mandaron a <b>{{ $administrador['correo'] }}</b>. El del súper administrador va solo en este correo.</p>
          @else
          <h1 class="titulo" style="margin:0 0 12px;{{ $f }};font-size:29px;line-height:36px;font-weight:800;color:#23282E">¡Hola, {{ $administrador['nombre'] }}! {{ $alta->nombre() }} ya está en {{ $marca }}.</h1>
          <p style="margin:0;{{ $f }};font-size:16px;line-height:25px;color:#3A434C">La dejamos con tus horarios, tu equipo y tu receta. Ya puedes entrar y agendar a tu primer paciente.</p>
          @endif
        </td></tr>

        <tr><td class="pad" style="padding:28px 40px 6px">
          <p style="margin:0 0 6px;{{ $f }};font-size:15px;color:#5C6670">{{ $interno ? 'Dirección de la clínica:' : 'La dirección de tu clínica (guárdala en tus favoritos):' }}</p>
          <p style="margin:0 0 16px;{{ $f }};font-size:19px;font-weight:800"><a href="{{ $url }}" style="color:#155E6B">{{ $alta->dominio() }}</a></p>
          <table role="presentation" cellpadding="0" cellspacing="0" border="0"><tr><td style="border-radius:12px;background:#1F7A8C">
            <a href="{{ $url }}" target="_blank" style="display:inline-block;padding:15px 28px;{{ $f }};font-size:16px;font-weight:700;color:#FFFFFF;text-decoration:none;border-radius:12px">{{ $interno ? 'Abrir la clínica' : 'Entrar a mi clínica' }}</a>
          </td></tr></table>
        </td></tr>

        <tr><td class="pad" style="padding:22px 40px 4px">
          @foreach ($accesos as $a)
          <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="border:2px solid {{ $a['tipo'] === 'super_admin' ? '#E8A23D' : '#1F7A8C' }};border-radius:16px;margin-bottom:14px">
            <tr><td style="padding:16px 20px 2px;{{ $f }};font-size:13px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#155E6B">{{ $a['rol'] }}</td></tr>
            <tr><td style="padding:0 20px 8px;{{ $f }};font-size:16px;font-weight:700;color:#23282E">{{ $a['nombre'] }}</td></tr>
            <tr><td style="padding:0 20px;{{ $f }};font-size:13px;color:#5C6670">Correo</td></tr>
            <tr><td style="padding:0 20px 8px;{{ $mono }};font-size:16px;font-weight:700;color:#23282E;word-break:break-all">{{ $a['correo'] }}</td></tr>
            <tr><td style="padding:0 20px;{{ $f }};font-size:13px;color:#5C6670">Contraseña</td></tr>
            <tr><td style="padding:0 20px 16px;{{ $mono }};font-size:18px;font-weight:700;color:#23282E">{{ $a['clave'] }}</td></tr>
          </table>
          @endforeach
          @if ($interno)
            @if ($alta->dato('notas'))<p style="margin:8px 0;{{ $f }};font-size:15px;line-height:23px;color:#3A434C"><b>También pidió</b> (hay que dejarlo a mano):<br>{!! nl2br(e($alta->dato('notas'))) !!}</p>@endif
            <p style="margin:8px 0 30px;{{ $f }};font-size:15px;line-height:23px;color:#3A434C">Queda a mano: servicios y precios, y facturación electrónica si la contrató.</p>
          @else
            <p style="margin:8px 0 0;{{ $f }};font-size:15px;line-height:23px;color:#3A434C">Dale a cada persona solo su usuario, y pídele que <a href="{{ $url }}/settings/security" style="color:#1F7A8C">cambie su contraseña</a> al entrar. Lo que ves en la receta, los horarios y los usuarios lo puedes cambiar cuando quieras.</p>
          @endif
        </td></tr>

        @unless ($interno)
        <tr><td class="pad" style="padding:22px 40px 34px">
          <p style="margin:0 0 6px;{{ $f }};font-size:18px;font-weight:800;color:#23282E">¿Alguna duda? Estamos a un mensaje</p>
          <p style="margin:0 0 16px;{{ $f }};font-size:15px;line-height:23px;color:#3A434C">Escríbenos por WhatsApp al <a href="{{ $whatsappUrl }}" style="color:#1F7A8C;font-weight:700">{{ $whatsappVisible }}</a> o responde a este correo. Te contesta una persona del equipo.</p>
          <p style="margin:0;{{ $f }};font-size:17px;font-weight:800;color:#155E6B">El equipo de {{ $marca }}</p>
        </td></tr>
        @endunless
      </table>
    </td></tr>

    <tr><td align="center" style="padding:22px 16px 0;{{ $f }};font-size:12px;line-height:19px;color:#8A9299">
      <b style="color:#5C6670">{{ $marca }}</b> · por FSTUDIOS<br>{{ $direccion }}<br>
      <a href="https://clinea.app" style="color:#1F7A8C;text-decoration:none">clinea.app</a> · <a href="mailto:{{ $correo }}" style="color:#1F7A8C;text-decoration:none">{{ $correo }}</a> · {{ $whatsappVisible }}
    </td></tr>
  </table>
</td></tr>
</table>
</body>
</html>
