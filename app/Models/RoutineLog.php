<?php

namespace App\Models;

use App\Services\UserClock;
use Illuminate\Database\Eloquent\Model;

class RoutineLog extends Model
{
    protected $fillable = ['user_id', 'routine_id', 'completed_at'];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Con rescue: si la racha falla, el entrenamiento se guarda igual.
        static::created(fn (RoutineLog $log) => rescue(function () use ($log) {
            $user = $log->user;
            $streak = UserStreak::of($user);
            $counted = $streak->countWorkout(
                UserClock::local($user, $log->completed_at),
                $user->notificationSetting?->training_days,
            );
            if ($counted) $streak->save();
        }));
    }

    public function routine()
    {
        return $this->belongsTo(Routine::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
