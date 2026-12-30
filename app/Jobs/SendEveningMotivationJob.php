<?php

namespace App\Jobs;

use App\Models\NotificationMessage;
use App\Models\User;
use App\Models\UserStreak;
use App\Services\NotificationService;
use App\Services\UserClock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SendEveningMotivationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(NotificationService $notifications): void
    {
        $users = User::query()
            ->whereHas('notificationSetting', function ($q) {
                $q->where('evening_motivation_enabled', true)
                  ->dueNow('evening_motivation_time');
            })
            ->whereHas('fcmTokens')
            ->get();

        foreach ($users as $user) {
            try {
                $firstName    = explode(' ', $user->name)[0];
                $trainedToday = $user->routineLogs()->whereBetween('completed_at', UserClock::today($user))->exists();
                $today        = UserClock::now($user);
                $setting      = $user->notificationSetting;

                if ($trainedToday) {
                    $template = NotificationMessage::random('motivacion', 'noche_entrenado');
                    $title    = "¡Excelente trabajo, {$firstName}! 🌙";
                    $body     = $template?->body ?? '¡Increíble esfuerzo hoy! 🏆 Descansa bien, mañana volvemos más fuertes.';
                } elseif (! $setting->isTrainingDay($today)
                    && UserStreak::of($user)->recoverUntil($today, $setting->training_days) !== $today->toDateString()) {
                    $title = "¡Buen descanso, {$firstName}! 🌙";
                    $body  = 'Hoy tocaba descansar: tus músculos crecen mientras te recuperas. 😴';
                } else {
                    $template = NotificationMessage::random('motivacion', 'noche_no_entrenado');
                    $title    = "¡Termina el día fuerte, {$firstName}! 🌙";
                    $body     = $template?->body ?? 'El día aún no termina. 🌆 Incluso 20 minutos de ejercicio marcan la diferencia.';
                }

                $notifications->sendToUser(
                    $user,
                    $title,
                    $body,
                    ['type' => 'evening_motivation']
                );
            } catch (\Throwable $e) {
                Log::error("EveningMotivation error for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
