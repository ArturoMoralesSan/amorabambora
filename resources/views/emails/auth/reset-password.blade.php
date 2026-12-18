@extends('emails.layout')

@section('title', 'Restablece tu contraseña')

@section('content')
    <h1 style="margin:0 0 12px;font-size:22px;color:#4e3c57;">Restablece tu contraseña</h1>
    <p>Hola {{ $name }}:</p>
    <p>Recibimos una solicitud para cambiar la contraseña de tu cuenta.</p>
    <p style="margin:24px 0;">
        <a href="{{ $url }}" style="background:#80516a;color:#ffffff;text-decoration:none;padding:13px 24px;border-radius:10px;font-weight:bold;display:inline-block;">Crear nueva contraseña</a>
    </p>
    <p style="font-size:13px;color:#6d6473;">El enlace vence en 60 minutos. Si tú no lo pediste, ignora este correo.</p>
    <p style="font-size:12px;color:#6d6473;word-break:break-all;">{{ $url }}</p>
@endsection
