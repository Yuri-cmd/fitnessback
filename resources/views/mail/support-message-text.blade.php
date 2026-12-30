{!! \App\Models\SupportMessage::SUBJECTS[$support->subject] !!}
De {!! $support->name !!} · {!! $support->email !!}

{!! $support->message !!}

Responde este correo y le llegará a {!! $support->name !!}.
