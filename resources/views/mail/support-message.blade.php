@extends('mail.layout')

@section('content')
<p style="margin:0 0 4px; font-size:20px; font-weight:800; line-height:1.3;">{{ \App\Models\SupportMessage::SUBJECTS[$support->subject] }}</p>
<p style="margin:0 0 20px; font-size:13px; color:#6B6F63;">De {{ $support->name }} · {{ $support->email }}</p>
<p style="margin:0 0 20px; padding:16px 18px; background:#F6F7F2; border-radius:14px;">{!! nl2br(e($support->message)) !!}</p>
<p style="margin:0; font-size:13px; color:#6B6F63;">Responde este correo y le llegará a {{ $support->name }}.</p>
@endsection
