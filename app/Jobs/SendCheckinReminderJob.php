<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\NotificationService;
use App\Services\UserClock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Avisa una sola vez, en la mañana del día en que toca el control. */
class SendCheckinReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TIME = '09:00';

    public function handle(NotificationService $notifications): void
    {
        $users = User::query()
            ->whereHas('notificationSetting', fn ($q) => $q->where('checkin_reminder_enabled', true)->dueNow(null, self::TIME))
            ->whereHas('fcmTokens')
            ->whereHas('progressCheckins')
            ->with('notificationSetting')
            ->get();

        foreach ($users as $user) {
            try {
                $last = $user->progressCheckins()->latest('id')->first();
                if (! $last->nextDueAt($user)->isSameDay(UserClock::now($user))) continue;

                $notifications->sendToUser(
                    $user,
                    'Toca tu control semanal 📸',
                    'Repite tus 3 fotos y tu peso para recibir tu calificación.',
                    ['type' => 'progress_checkin']
                );
            } catch (\Throwable $e) {
                Log::error("CheckinReminder error for user {$user->id}: ".$e->getMessage());
            }
        }
    }
}
