<?php

namespace App\Jobs;

use App\Mail\SupportMessageMail;
use App\Models\SupportMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Envía a Soporte los mensajes de la web que falten. Los que fallan se quedan para la próxima. */
class SendSupportMessagesJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Con «log» el correo todavía no está configurado: se quedan guardados.
        if (config('mail.default') === 'log') return;

        foreach (SupportMessage::whereNull('emailed_at')->oldest('id')->limit(20)->get() as $message) {
            try {
                Mail::to(config('mail.support_address'))->send(new SupportMessageMail($message));
                $message->update(['emailed_at' => now()]);
            } catch (\Throwable $e) {
                Log::error("SupportMessage {$message->id}: " . $e->getMessage());

                return; // Si el correo no responde, los demás tampoco saldrían.
            }
        }
    }
}
