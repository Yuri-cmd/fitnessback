<?php

use App\Jobs\SendBirthdayGreetingJob;
use App\Jobs\SendCheckinReminderJob;
use App\Jobs\SendDailyRemindersJob;
use App\Jobs\SendEveningMotivationJob;
use App\Jobs\SendMorningMotivationJob;
use App\Jobs\SendWaterReminderJob;
use App\Jobs\SendWorkoutReminderJob;
use App\Jobs\UpdateStreaksJob;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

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
] as $name => $job) {
    Schedule::job(new $job, null, 'sync')->everyMinute()->name($name);
}
