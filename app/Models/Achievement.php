<?php

namespace App\Models;

use App\Services\UserClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class Achievement extends Model
{
    protected $fillable = ['name', 'description', 'icon', 'type', 'threshold'];

    /** Otorga al usuario los logros que ya cumple. */
    public static function award(User $user): void
    {
        $pending = self::whereNotIn('id', $user->achievements()->pluck('achievements.id'))->get();

        foreach ($pending->groupBy('type') as $type => $achievements) {
            $best = self::best($user, $type);
            foreach ($achievements->where('threshold', '<=', $best) as $achievement) {
                $user->achievements()->attach($achievement->id, ['earned_at' => now()]);
            }
        }
    }

    /**
     * Todos los logros. Primero los conseguidos, del más reciente al más antiguo; después los que
     * faltan con su avance, del más cercano al más lejano.
     */
    public static function listFor(User $user): Collection
    {
        self::award($user);
        $earnedAt = $user->achievements()->pluck('earned_at', 'achievements.id');
        [$earned, $missing] = self::orderBy('id')->get()->partition(fn (self $a) => $earnedAt->has($a->id));
        $progress = $missing->pluck('type')->unique()
            ->mapWithKeys(fn (string $type) => [$type => self::progress($user, $type)]);

        return $earned->sortByDesc(fn (self $a) => $earnedAt[$a->id])
            ->concat($missing->sortByDesc(fn (self $a) => $progress[$a->type] / $a->threshold))
            ->map(fn (self $a) => [
                ...$a->only('id', 'name', 'description', 'icon', 'type', 'threshold'),
                'progress' => $earnedAt->has($a->id) ? null : $progress[$a->type],
                'earned_at' => $earnedAt->has($a->id) ? Carbon::parse($earnedAt[$a->id])->toIso8601ZuluString() : null,
            ])
            ->values();
    }

    /** La mejor marca del usuario: la que otorga el logro. */
    private static function best(User $user, string $type): float
    {
        return (float) match ($type) {
            'routine_count' => $user->routineLogs()->count(),
            'streak' => UserStreak::of($user)->best_workout_streak,
            'water_daily' => $user->waterLogs()->get(['logged_at', 'amount_ml'])
                ->groupBy(fn (WaterLog $log) => UserClock::local($user, $log->logged_at)->toDateString())
                ->map->sum('amount_ml')->max(),
            // Los kilos que movió en su entrenamiento más pesado: peso por repeticiones de cada serie.
            'session_volume' => WorkoutSetLog::where('user_id', $user->id)->whereNotNull('routine_log_id')
                ->groupBy('routine_log_id')->selectRaw('SUM(reps_done * weight_kg) as volume')->pluck('volume')->max(),
            default => 0,
        };
    }

    /** Lo que lleva hacia un logro que le falta. La racha y el agua del día vuelven a empezar de cero. */
    private static function progress(User $user, string $type): float
    {
        return (float) match ($type) {
            'streak' => UserStreak::of($user)->workoutStreakOn(UserClock::now($user)),
            'water_daily' => $user->waterLogs()->whereBetween('logged_at', UserClock::today($user))->sum('amount_ml'),
            default => self::best($user, $type),
        };
    }

    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('earned_at')->withTimestamps();
    }
}
