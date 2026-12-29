<?php

namespace App\Jobs;

use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\UserClock;
use App\Services\WeeklySummary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Pesarse, registrar la comida y resumen del lunes. Solo avisa si hace falta. */
class SendDailyRemindersJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const REPORT_TIME = '08:00';

    public function handle(NotificationService $notifications, WeeklySummary $summary): void
    {
        foreach ($this->due('weigh_in_reminder_enabled', 'weigh_in_reminder_time') as $user) {
            // Con pesarse cada 2 o 3 días basta para ver la tendencia.
            $recent = UserClock::stored(UserClock::now($user)->startOfDay()->subDay());
            if ($user->weightLogs()->where('created_at', '>=', $recent)->exists()) continue;
            $this->send($notifications, $user, 'Buen momento para pesarte ⚖️',
                'En ayunas y después de ir al baño: así tu tendencia es más precisa.', 'weigh_in_reminder');
        }

        foreach ($this->due('meal_reminder_enabled', 'meal_reminder_time') as $user) {
            $now = UserClock::now($user);
            $usesDiet = $user->dietPlans()->exists()
                || $user->mealLogs()->whereDate('meal_date', '>=', $now->copy()->subDays(14)->toDateString())->exists();
            if (! $usesDiet || $user->mealLogs()->whereDate('meal_date', $now->toDateString())->exists()) continue;
            $this->send($notifications, $user, '¿Qué comiste hoy? 🍽️',
                'Todavía no registras comidas. Una foto o una de tus favoritas y listo.', 'meal_reminder');
        }

        foreach ($this->due('weekly_report_enabled', null, self::REPORT_TIME) as $user) {
            if (! UserClock::now($user)->isMonday()) continue;
            if (! WeeklySummary::hasActivity($summary->stats($user, $summary->lastWeek($user)))) continue;
            $this->send($notifications, $user, 'Tu resumen semanal está listo 📊',
                'Mira cómo te fue y qué ajustar esta semana.', 'weekly_report');
        }
    }

    private function due(string $enabled, ?string $column, ?string $time = null)
    {
        return User::query()
            ->whereHas('notificationSetting', fn ($q) => $q->where($enabled, true)->dueNow($column, $time))
            ->whereHas('fcmTokens')
            ->with('notificationSetting')
            ->get();
    }

    private function send(NotificationService $notifications, User $user, string $title, string $body, string $type): void
    {
        try {
            $notifications->sendToUser($user, $title, $body, ['type' => $type]);
        } catch (\Throwable $e) {
            Log::error("{$type} error for user {$user->id}: ".$e->getMessage());
        }
    }
}
