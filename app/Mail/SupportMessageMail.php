<?php

namespace App\Mail;

use App\Models\SupportMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Un mensaje de la web para Soporte. Al responderlo, la respuesta le llega a quien escribió. */
class SupportMessageMail extends Mailable
{
    public function __construct(public readonly SupportMessage $support) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->support->email, $this->support->name)],
            subject: 'Soporte: ' . SupportMessage::SUBJECTS[$this->support->subject],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.support-message', text: 'mail.support-message-text');
    }
}
