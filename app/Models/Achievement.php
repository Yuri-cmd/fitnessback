<?php

namespace App\Models;

use App\Services\UserClock;
use Illuminate\Database\Eloquent\Model;

class Achievement extends Model
{
    protected $fillable = ['name', 'description', 'icon', 'type', 'threshold'];

    /** Otorga al usuario los logros que ya cumple. */
    public static function award(User $user): void
    {
        $pending = self::whereNotIn('id', $user->achievements()->pluck('achievements.id'))->get();
        if ($pending->isEmpty()) return;

        $reached = [
            'routine_count' => $user->routineLogs()->count(),
            'streak' => UserStreak::of($user)->best_workout_streak,
            'water_daily' => (int) $user->waterLogs()->whereBetween('logged_at', UserClock::today($user))->sum('amount_ml'),
        ];

        foreach ($pending as $achievement) {
            if (($reached[$achievement->type] ?? 0) >= $achievement->threshold) {
                $user->achievements()->attach($achievement->id, ['earned_at' => now()]);
            }
        }
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('earned_at')->withTimestamps();
    }
}
