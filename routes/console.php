<?php

use App\Jobs\SendBirthdayGreetingJob;
use App\Jobs\SendCheckinReminderJob;
use App\Jobs\SendDailyRemindersJob;
use App\Jobs\SendEveningMotivationJob;
use App\Jobs\SendMorningMotivationJob;
use App\Jobs\SendSupportMessagesJob;
use App\Jobs\SendWaterReminderJob;
use App\Jobs\SendWorkoutReminderJob;
use App\Jobs\UpdateStreaksJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('mail:check', function () {
    $to = config('mail.support_address');
    try {
        Mail::raw(
            'Si lees esto, Power Stack ya puede enviar correos: los códigos para recuperar la contraseña y los mensajes de Soporte.',
            fn ($mail) => $mail->to($to)->subject('Power Stack: correo de prueba'),
        );
    } catch (\Throwable $e) {
        $this->error($e->getMessage());

        return 1;
    }
    $this->info("Correo de prueba enviado a {$to}.");
})->purpose('Envía un correo de prueba a Soporte');

// Cada minuto, cada trabajo busca a quién le toca ahora en su hora local.
// Van en 'sync' porque el servidor no tiene un worker de colas para este proyecto.
foreach ([
    'workout-reminders' => SendWorkoutReminderJob::class,
    'daily-reminders' => SendDailyRemindersJob::class,
    'water-reminders' => SendWaterReminderJob::class,
    'morning-motivation' => SendMorningMotivationJob::class,
    'evening-motivation' => SendEveningMotivationJob::class,
    'birthday-greetings' => SendBirthdayGreetingJob::class,
    'checkin-reminders' => SendCheckinReminderJob::class,
    'update-streaks' => UpdateStreaksJob::class,
    'support-messages' => SendSupportMessagesJob::class,
] as $name => $job) {
    Schedule::job(new $job, null, 'sync')->everyMinute()->name($name);
}
