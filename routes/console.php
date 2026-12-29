<?php

use App\Jobs\SendWorkoutReminderJob;
use App\Jobs\SendWaterReminderJob;
use App\Jobs\UpdateStreaksJob;
use App\Jobs\SendMorningMotivationJob;
use App\Jobs\SendEveningMotivationJob;
use App\Jobs\SendBirthdayGreetingJob;
use App\Jobs\SendCheckinReminderJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Cada minuto revisa qué usuarios tienen recordatorio configurado para ahora
Schedule::job(new SendWorkoutReminderJob)->everyMinute()->name('workout-reminders');
Schedule::job(new SendWaterReminderJob)->everyMinute()->name('water-reminders');

// Cada día a medianoche actualiza/reinicia las rachas
Schedule::job(new UpdateStreaksJob)->dailyAt('00:05')->name('update-streaks');

// Motivación mañanera y nocturna según hora configurada por el usuario
Schedule::job(new SendMorningMotivationJob)->everyMinute()->name('morning-motivation');
Schedule::job(new SendEveningMotivationJob)->everyMinute()->name('evening-motivation');

// Felicitación de cumpleaños a las 08:00 (hora del servidor = Perú)
Schedule::job(new SendBirthdayGreetingJob)->dailyAt('08:00')->name('birthday-greetings');

// Recordatorio del control semanal con fotos
Schedule::job(new SendCheckinReminderJob)->dailyAt('09:00')->name('checkin-reminders');
