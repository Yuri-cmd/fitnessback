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

class SendBirthdayGreetingJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    private const TIME = '08:00';

    public function handle(NotificationService $notifications): void
    {
        $users = User::query()
            ->whereHas('notificationSetting', function ($q) {
                $q->where('birthday_notification_enabled', true)
                  ->dueNow(null, self::TIME);
            })
            ->whereHas('profile', fn ($q) => $q->whereNotNull('birth_date'))
            ->whereHas('fcmTokens')
            ->with(['profile', 'notificationSetting'])
            ->get();

        foreach ($users as $user) {
            try {
                $today = UserClock::now($user);
                $birth = $user->profile->birth_date;
                if ($birth->format('m-d') !== $today->format('m-d')) continue;

                $firstName = explode(' ', $user->name)[0];
                $age       = $today->year - $birth->year;
                $ageText   = $age ? " ¡{$age} años!" : '';
                $template  = NotificationMessage::random('cumpleanos');
                $body      = $template?->body ?? 'Que este nuevo año de vida esté lleno de metas alcanzadas y récords personales. 🏋️🎂';

                $notifications->sendToUser(
                    $user,
                    "¡Feliz cumpleaños, {$firstName}!{$ageText} 🎂🎉",
                    $body,
                    ['type' => 'birthday_greeting']
                );
            } catch (\Throwable $e) {
                Log::error("BirthdayGreeting error for user {$user->id}: " . $e->getMessage());
            }
        }
    }
}
