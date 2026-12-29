<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\NotificationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Avisa una sola vez, el día en que se cumple una semana del último control. */
class SendCheckinReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(NotificationService $notifications): void
    {
        $day = now()->subDays(7);

        $users = User::query()
            ->whereHas('fcmTokens')
            ->whereHas('progressCheckins', fn ($q) => $q->whereBetween('created_at', [$day->copy()->startOfDay(), $day->copy()->endOfDay()]))
            ->whereDoesntHave('progressCheckins', fn ($q) => $q->where('created_at', '>', $day->copy()->endOfDay()))
            ->get();

        foreach ($users as $user) {
            try {
                $notifications->sendToUser(
                    $user,
                    'Toca tu control semanal 📸',
                    'Registra tu peso y tus 3 fotos para ver cuánto avanzaste.',
                    ['type' => 'progress_checkin']
                );
            } catch (\Throwable $e) {
                Log::error("CheckinReminder error for user {$user->id}: ".$e->getMessage());
            }
        }
    }
}
