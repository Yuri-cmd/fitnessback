<?php

namespace App\Services;

use App\Models\DietPlan;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Revisa cada dos semanas si el peso real avanza al ritmo sano para el
 * objetivo y propone subir o bajar las calorías en pasos pequeños.
 */
class CalorieAdjuster
{
    /** Días que deben pasar desde el plan o el último ajuste. */
    public const CHECK_DAYS = 14;

    /** Ritmo sano en % del peso corporal por semana: [mínimo, máximo]. */
    private const RANGES = [
        'lose' => [-1.0, -0.25],
        'maintain' => [-0.25, 0.25],
        'gain' => [0.1, 0.5],
    ];

    public function __construct(private NutritionCalculator $calculator) {}

    /**
     * @return array<string, mixed>
     */
    public function evaluate(User $user, DietPlan $plan, ?Carbon $now = null): array
    {
        $now ??= now();
        $since = Carbon::parse($plan->adjusted_at ?? $plan->created_at);
        $nextCheck = $since->copy()->addDays(self::CHECK_DAYS);
        [$min, $max] = self::RANGES[$plan->goal] ?? self::RANGES['maintain'];

        $base = [
            'goal' => $plan->goal,
            'calories' => $plan->calories,
            'range_percent' => [$min, $max],
            'next_check_at' => $nextCheck->toDateString(),
            'weekly_rate' => null,
            'weekly_percent' => null,
            'avg_intake' => null,
            'logged_days' => 0,
            'new_targets' => null,
            'delta' => 0,
        ];

        if ($now->lt($nextCheck)) {
            $days = (int) ceil($now->diffInDays($nextCheck, false));

            return $base + [
                'status' => 'waiting',
                'title' => 'Primera revisión en '.$days.' '.($days === 1 ? 'día' : 'días'),
                'message' => 'Sigue tu plan y pésate 2 o 3 veces por semana. Con eso veremos si tus calorías están bien.',
            ];
        }

        $rate = $this->weeklyRate($user, $since->copy()->max($now->copy()->subDays(28)), $now);
        if ($rate === null) {
            return array_merge($base, [
                'status' => 'waiting',
                'next_check_at' => $now->toDateString(),
                'title' => 'Faltan registros de peso',
                'message' => 'Pésate al menos 4 días en un lapso de 10 días para que podamos revisar tus calorías.',
            ]);
        }

        [$kgPerWeek, $bodyWeight] = $rate;
        $pct = $kgPerWeek / $bodyWeight * 100;
        $base['weekly_rate'] = round($kgPerWeek, 2);
        $base['weekly_percent'] = round($pct, 2);

        [$avgIntake, $loggedDays] = $this->intake($user, $since->copy()->max($now->copy()->subDays(14)), $now);
        $base['avg_intake'] = $avgIntake;
        $base['logged_days'] = $loggedDays;

        $delta = match ($plan->goal) {
            'lose' => $pct > $max ? ($pct > 0.1 ? -200 : -150) : ($pct < $min ? 150 : 0),
            'gain' => $pct < $min ? ($pct < -0.1 ? 200 : 150) : ($pct > $max ? -150 : 0),
            default => $pct > $max ? -100 : ($pct < $min ? 100 : 0),
        };

        if ($delta === 0) {
            return $base + [
                'status' => 'on_track',
                'title' => 'Vas a buen ritmo',
                'message' => 'Tu peso avanza al ritmo sano para tu objetivo. Mantén tus calorías como están.',
            ];
        }

        // Con suficientes registros de comidas, primero se revisa si se cumple la meta.
        if ($avgIntake !== null) {
            $over = $delta < 0 && $avgIntake > $plan->calories * 1.1;
            $under = $delta > 0 && $avgIntake < $plan->calories * 0.9;
            if ($over || $under) {
                return $base + [
                    'status' => 'adherence',
                    'title' => $over ? 'Primero acércate a tu meta' : 'Te falta comer lo planificado',
                    'message' => "Registraste en promedio {$avgIntake} kcal al día y tu meta es {$plan->calories}. "
                        .($over
                            ? 'Antes de bajar la meta, intenta cumplirla un par de semanas.'
                            : 'Antes de subir la meta, intenta llegar a ella todos los días.'),
                ];
            }
        }

        $floor = $this->calculator->minimumCalories($user->profile);
        $ceiling = (int) (($user->profile?->tdee ?? $plan->calories) + 700);
        $new = max($floor, min($ceiling, $plan->calories + $delta));

        if ($new === $plan->calories) {
            return $base + [
                'status' => 'limit',
                'title' => $delta < 0 ? 'Ya estás en el mínimo seguro' : 'Ya estás en el máximo recomendado',
                'message' => $delta < 0
                    ? 'No conviene comer menos. Para avanzar, suma actividad: más pasos al día o una sesión extra.'
                    : 'No conviene subir más las calorías. Revisa que estés registrando todo lo que comes.',
            ];
        }

        $delta = $new - $plan->calories;
        $up = $delta > 0;

        return array_merge($base, [
            'status' => 'adjust',
            'delta' => $delta,
            'new_targets' => $this->calculator->forCalories($new, $plan->protein_g),
            'title' => ($up ? 'Sube' : 'Baja').' a '.$new.' kcal al día',
            'message' => $this->reason($plan->goal, $pct, $up),
        ]);
    }

    public function apply(DietPlan $plan, array $evaluation, ?Carbon $now = null): DietPlan
    {
        $history = $plan->adjustments ?? [];
        $history[] = [
            'date' => ($now ?? now())->toDateString(),
            'from' => $plan->calories,
            'to' => $evaluation['new_targets']['calories'],
            'weekly_percent' => $evaluation['weekly_percent'],
        ];

        $plan->fill([
            ...$evaluation['new_targets'],
            'adjusted_at' => $now ?? now(),
            'adjustments' => $history,
        ])->save();

        return $plan;
    }

    private function reason(string $goal, float $pct, bool $up): string
    {
        $rate = str_replace('.', ',', number_format(abs($pct), 1));
        $moving = $pct < 0 ? "bajando {$rate}\u{00A0}% por semana" : "subiendo {$rate}\u{00A0}% por semana";
        if (abs($pct) < 0.1) $moving = 'estable';

        return match ($goal) {
            'lose' => $up
                ? "Estás {$moving}: demasiado rápido, puedes perder músculo. Comer un poco más lo hace sostenible."
                : "Tu peso está {$moving}. Para bajar entre 0,25 y 1\u{00A0}% por semana conviene comer un poco menos.",
            'gain' => $up
                ? "Tu peso está {$moving}. Para ganar músculo conviene subir entre 0,1 y 0,5\u{00A0}% por semana."
                : "Estás {$moving}: más rápido de lo que se convierte en músculo. Comer un poco menos evita sumar grasa.",
            default => "Tu peso está {$moving}. Un pequeño ajuste te mantiene estable.",
        };
    }

    /**
     * Ritmo en kg/semana por regresión lineal de la media móvil de 7 días.
     *
     * @return array{0: float, 1: float}|null [kg por semana, peso actual (media)]
     */
    private function weeklyRate(User $user, Carbon $from, Carbon $to): ?array
    {
        $byDay = $user->weightLogs()
            ->where('created_at', '>=', $from->copy()->subDays(6)->startOfDay())
            ->where('created_at', '<=', $to)
            ->orderBy('created_at')
            ->get(['weight', 'created_at'])
            ->groupBy(fn($log) => $log->created_at->toDateString())
            ->map(fn($logs) => (float) $logs->last()->weight);

        $days = $byDay->keys()->map(fn($d) => Carbon::parse($d))->values();
        $points = [];
        foreach ($days as $i => $day) {
            if ($day->lt($from->copy()->startOfDay())) continue;
            $window = $days->filter(fn($d) => $d->lte($day) && $d->diffInDays($day) < 7);
            $avg = $window->map(fn($d) => $byDay[$d->toDateString()])->avg();
            $points[] = [$day, $avg];
        }

        if (count($points) < 4) return null;
        $first = $points[0][0];
        $span = $first->diffInDays(end($points)[0]);
        if ($span < 10) return null;

        $xs = array_map(fn($p) => $first->diffInDays($p[0]), $points);
        $ys = array_column($points, 1);
        $mx = array_sum($xs) / count($xs);
        $my = array_sum($ys) / count($ys);
        $num = $den = 0.0;
        foreach ($xs as $i => $x) {
            $num += ($x - $mx) * ($ys[$i] - $my);
            $den += ($x - $mx) ** 2;
        }
        if ($den == 0.0) return null;

        return [$num / $den * 7, end($ys)];
    }

    /**
     * Promedio de calorías registradas, solo si se registró al menos la mitad de los días.
     *
     * @return array{0: int|null, 1: int}
     */
    private function intake(User $user, Carbon $from, Carbon $to): array
    {
        $byDay = $user->mealLogs()
            ->whereBetween('meal_date', [$from->toDateString(), $to->copy()->subDay()->toDateString()])
            ->get(['meal_date', 'calories'])
            ->groupBy(fn($m) => Carbon::parse($m->meal_date)->toDateString())
            ->map(fn($meals) => $meals->sum('calories'));

        $days = $byDay->count();
        $span = max(1, $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()));

        return $days >= max(4, (int) ceil($span / 2))
            ? [(int) round($byDay->avg()), $days]
            : [null, $days];
    }
}
