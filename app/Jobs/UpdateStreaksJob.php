<?php

namespace App\Jobs;

use App\Models\User;
use App\Models\UserStreak;
use App\Services\UserClock;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/** Al empezar el día de cada usuario, cierra el anterior: suma a sus rachas o las reinicia. */
class UpdateStreaksJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TIME = '00:05';

    private const ML_PER_GLASS = 250;

    public function handle(): void
    {
        User::query()
            ->whereHas('notificationSetting', fn ($q) => $q->dueNow(null, self::TIME))
            ->with(['streak', 'notificationSetting'])
            ->chunkById(100, function ($users) {
                foreach ($users as $user) {
                    try {
                        $this->closeYesterday($user);
                    } catch (\Throwable $e) {
                        Log::error("UpdateStreaks error for user {$user->id}: ".$e->getMessage());
                    }
                }
            });
    }

    private function closeYesterday(User $user): void
    {
        $yesterday = UserClock::now($user)->subDay();
        $range = [UserClock::stored($yesterday->copy()->startOfDay()), UserClock::stored($yesterday->copy()->endOfDay())];
        $goalMl = ($user->notificationSetting->water_goal_glasses ?? 8) * self::ML_PER_GLASS;

        $done = [
            'workout' => $user->routineLogs()->whereBetween('completed_at', $range)->exists(),
            'water' => (int) $user->waterLogs()->whereBetween('logged_at', $range)->sum('amount_ml') >= $goalMl,
        ];

        $streak = $user->streak ?? UserStreak::firstOrCreate(['user_id' => $user->id]);
        foreach ($done as $type => $met) {
            if ($met) {
                $streak->countDay($type, $yesterday);
            } else {
                $streak->{"{$type}_streak"} = 0;
            }
        }
        $streak->save();
    }
}
