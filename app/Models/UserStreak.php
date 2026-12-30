<?php

namespace App\Models;

use App\Services\UserClock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class UserStreak extends Model
{
    /** Días de descanso seguidos que aguanta la racha de quien no eligió sus días de entrenamiento. */
    private const MAX_REST_DAYS = 2;

    protected $attributes = [
        'workout_streak' => 0,
        'water_streak' => 0,
        'best_workout_streak' => 0,
        'best_water_streak' => 0,
    ];

    protected $fillable = [
        'user_id',
        'workout_streak',
        'water_streak',
        'best_workout_streak',
        'best_water_streak',
        'last_workout_date',
        'workout_due_date',
        'last_water_date',
    ];

    protected $casts = [
        'last_workout_date' => 'date',
        'workout_due_date'  => 'date',
        'last_water_date'   => 'date',
    ];

    /**
     * La racha del usuario. Si falta calcularla sale de su historial, y mientras no se sepa su
     * hora local no se guarda: los entrenamientos de la noche caerían en el día siguiente.
     */
    public static function of(User $user): self
    {
        $streak = $user->streak ?? self::firstOrCreate(['user_id' => $user->id]);

        if (! $streak->workout_due_date || ! UserClock::isKnown($user)) {
            $streak->replay($user);
            if (UserClock::isKnown($user)) $streak->save();
        }

        return $streak;
    }

    /** Racha de entreno en ese día: cero si ya se le pasó el plazo para volver a entrenar. */
    public function workoutStreakOn(Carbon $day): int
    {
        $due = $this->workout_due_date?->toDateString();

        return $due !== null && $day->toDateString() <= $due ? $this->workout_streak : 0;
    }

    /**
     * Suma un día entrenado y dice si contó: cada día cuenta una vez. Descansar no corta la
     * racha; empieza de nuevo si se saltó un entrenamiento que tocaba y no lo recuperó.
     *
     * @param  int[]|null  $trainingDays  Días en que toca entrenar (1 = lunes).
     */
    public function countWorkout(Carbon $day, ?array $trainingDays): bool
    {
        $date = $day->toDateString();
        if ($this->last_workout_date && $date <= $this->last_workout_date->toDateString()) return false;

        $this->workout_streak = $this->workoutStreakOn($day) + 1;
        $this->best_workout_streak = max($this->workout_streak, $this->best_workout_streak);
        $this->last_workout_date = $date;
        $this->workout_due_date = self::dueAfter($day, $trainingDays);

        return true;
    }

    /**
     * Cambiaron sus días de entrenamiento: valen de hoy en adelante, sin juzgar los que ya pasaron.
     *
     * @param  int[]|null  $trainingDays
     */
    public function reschedule(Carbon $today, ?array $trainingDays): void
    {
        if (! $this->workoutStreakOn($today)) return;

        $yesterday = $today->copy()->subDay()->toDateString();
        $from = max($this->last_workout_date->toDateString(), $yesterday);
        $this->workout_due_date = self::dueAfter(Carbon::parse($from), $trainingDays);
    }

    /**
     * Último día para recuperar el entrenamiento que se saltó sin perder la racha, o null si
     * no le falta ninguno.
     *
     * @param  int[]|null  $trainingDays
     */
    public function recoverUntil(Carbon $today, ?array $trainingDays): ?string
    {
        if (! $trainingDays || ! $this->workoutStreakOn($today)) return null;

        // Si el próximo que toca, contando hoy, cae después del plazo, el anterior ya se pasó.
        $due = $this->workout_due_date->toDateString();
        [$next] = self::upcoming($today->copy()->subDay(), $trainingDays);

        return $next->toDateString() > $due ? $due : null;
    }

    /** Suma un día con la meta de agua cumplida. Aquí sí cuentan los días seguidos. */
    public function countWater(Carbon $day): void
    {
        $last = $this->last_water_date?->toDateString();
        if ($last === $day->toDateString()) return;

        $this->water_streak = $last === $day->copy()->subDay()->toDateString() ? $this->water_streak + 1 : 1;
        $this->best_water_streak = max($this->water_streak, $this->best_water_streak);
        $this->last_water_date = $day->toDateString();
    }

    private function replay(User $user): void
    {
        $this->workout_streak = 0;
        $this->last_workout_date = $this->workout_due_date = null;

        foreach ($user->routineLogs()->orderBy('completed_at')->pluck('completed_at') as $at) {
            $this->countWorkout(UserClock::local($user, $at), $user->notificationSetting?->training_days);
        }
    }

    /**
     * Último día para volver a entrenar sin perder la racha. Con días elegidos es la víspera del
     * segundo que toca: si se salta el primero, puede recuperarlo hasta que llegue el siguiente.
     *
     * @param  int[]|null  $trainingDays
     */
    private static function dueAfter(Carbon $day, ?array $trainingDays): string
    {
        $due = $trainingDays
            ? self::upcoming($day, $trainingDays)[1]->subDay()
            : $day->copy()->addDays(self::MAX_REST_DAYS + 1);

        return $due->toDateString();
    }

    /**
     * Los dos próximos días de entrenamiento después de $day.
     *
     * @param  int[]  $trainingDays
     * @return Carbon[]
     */
    private static function upcoming(Carbon $day, array $trainingDays): array
    {
        return collect(range(1, 14))
            ->map(fn (int $i) => $day->copy()->addDays($i))
            ->filter(fn (Carbon $date) => in_array($date->dayOfWeekIso, $trainingDays))
            ->take(2)->values()->all();
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
