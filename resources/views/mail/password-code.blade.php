@extends('mail.layout')

@section('content')
<p style="margin:0 0 12px; font-size:22px; font-weight:800; line-height:1.3;">Hola, {{ $firstName }}</p>
<p style="margin:0 0 20px;">Escribe este código en la app para elegir una contraseña nueva:</p>
<p style="margin:0 0 20px; padding:18px 0; background:#EEF5DA; border-radius:14px; text-align:center; font-size:36px; font-weight:800; letter-spacing:8px; line-height:1.2;">{{ $code }}</p>
<p style="margin:0 0 12px;">Vence en {{ $minutes }} minutos.</p>
<p style="margin:0; font-size:13px; color:#6B6F63;">Si no lo pediste, ignora este correo: tu contraseña sigue igual. No compartas el código con nadie.</p>
@endsection
