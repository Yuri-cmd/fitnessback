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

class SendWaterReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(NotificationService $notifications): void
    {
        $users = User::query()
            ->whereHas('notificationSetting', function ($q) {
                $q->where('water_reminder_enabled', true)
                  ->dueNow('water_reminder_times', json: true);
            })
            ->whereHas('fcmTokens')
            ->get();

        foreach ($users as $user) {
            try {
                $setting      = $user->notificationSetting;
                $goalGlasses  = $setting->water_goal_glasses ?? 8;
                $totalMl      = (int) $user->waterLogs()
                                    ->whereBetween('logged_at', UserClock::today($user))
                                    ->sum('amount_ml');
                $glassesLogged = (int) floor($totalMl / 250);

                if ($glassesLogged >= $goalGlasses) {
                    continue;
                }

                $remaining = $goalGlasses - $glassesLogged;

                if ($glassesLogged === 0) {
                    $template = NotificationMessage::random('agua', 'cero_vasos');
                    $body     = str_replace('{meta}', $goalGlasses, $template?->body
                        ?? "¡Recuerda hidratarte! Tu meta es {$goalGlasses} vasos hoy. 💧");
                } else {
                    $template = NotificationMessage::random('agua', 'progreso');
                    $body     = str_replace(
                        ['{vasos}', '{meta}', '{faltan}'],
                        [$glassesLogged, $goalGlasses, $remaining],
                        $template?->body ?? "Ya llevas {$glassesLogged}/{$goalGlasses} vasos. ¡Te faltan {$remaining} más! 💧"
                    );
                }

                $notifications->sendToUser(
                    $user,
                    '¡Hora de tomar agua!',
                    $body,
                    ['type' => 'water_reminder']
                );
            } catch (\Throwable $e) {
                Log::error("WaterReminder error for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
