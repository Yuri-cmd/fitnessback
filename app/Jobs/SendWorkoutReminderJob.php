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

class SendWorkoutReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(NotificationService $notifications): void
    {
        $users = User::query()
            ->whereHas('notificationSetting', function ($q) {
                $q->where('workout_reminder_enabled', true)
                  ->dueNow('workout_reminder_time');
            })
            ->whereHas('fcmTokens')
            ->get();

        foreach ($users as $user) {
            try {
                $today = UserClock::now($user);
                if (! $user->notificationSetting->isTrainingDay($today)) continue;
                if ($user->routineLogs()->whereBetween('completed_at', UserClock::today($user))->exists()) continue;

                $record = UserStreak::of($user);
                $streak = $record->workoutStreakOn($today);

                if ($streak > 0) {
                    // Solo se avisa que puede perderla el último día que le queda.
                    $body = $record->workout_due_date->toDateString() === $today->toDateString()
                        ? NotificationMessage::random('recordatorio', 'con_racha')?->body
                            ?? '¡No pierdas tu racha de {racha} {dias}! Entrena hoy para mantenerla. 💪'
                        : 'Tu racha de {racha} {dias} te está esperando. ¡Un entrenamiento más y sigue creciendo! 🏆';
                    $body = str_replace(['{racha}', '{dias}'], [$streak, $streak === 1 ? 'día' : 'días'], $body);
                } else {
                    $template = NotificationMessage::random('recordatorio', 'sin_racha');
                    $body     = $template?->body ?? '¡Es hora de entrenar! Un día más cerca de tus metas. 💪';
                }

                $notifications->sendToUser(
                    $user,
                    $user->notificationSetting->training_days ? 'Hoy toca entrenar 💪' : '¿Ya entrenaste hoy?',
                    $body,
                    ['type' => 'workout_reminder']
                );
            } catch (\Throwable $e) {
                Log::error("WorkoutReminder error for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
