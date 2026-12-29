<?php

namespace App\Jobs;

use App\Models\NotificationMessage;
use App\Models\User;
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
                $days = $user->notificationSetting->training_days;
                if ($days && ! in_array(UserClock::now($user)->dayOfWeekIso, $days, true)) continue;
                if ($user->routineLogs()->whereBetween('completed_at', UserClock::today($user))->exists()) continue;

                $streak = $user->streak?->workout_streak ?? 0;

                if ($streak > 0) {
                    $unit     = $streak === 1 ? 'día' : 'días';
                    $template = NotificationMessage::random('recordatorio', 'con_racha');
                    $body     = str_replace(
                        ['{racha}', '{dias}'],
                        [$streak, $unit],
                        $template?->body ?? "¡No pierdas tu racha de {$streak} {$unit}! Entrena hoy para mantenerla. 💪"
                    );
                } else {
                    $template = NotificationMessage::random('recordatorio', 'sin_racha');
                    $body     = $template?->body ?? '¡Es hora de entrenar! Un día más cerca de tus metas. 💪';
                }

                $notifications->sendToUser(
                    $user,
                    $days ? 'Hoy toca entrenar 💪' : '¿Ya entrenaste hoy?',
                    $body,
                    ['type' => 'workout_reminder']
                );
            } catch (\Throwable $e) {
                Log::error("WorkoutReminder error for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
