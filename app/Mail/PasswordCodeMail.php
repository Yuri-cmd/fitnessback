<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class PasswordCodeMail extends Mailable
{
    public function __construct(
        public readonly string $firstName,
        public readonly string $code,
        public readonly int $minutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [config('mail.support_address')],
            subject: "{$this->code} es tu código de Power Stack",
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.password-code', text: 'mail.password-code-text');
    }
}
