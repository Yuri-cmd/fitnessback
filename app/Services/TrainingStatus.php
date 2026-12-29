<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkoutSetLog;
use Illuminate\Support\Carbon;

/** Detecta estancamientos y decide si conviene una semana de descarga. */
class TrainingStatus
{
    public const DELOAD_DAYS = 7;

    /** Sesiones mínimas por ejercicio y días que deben abarcar. */
    private const MIN_SESSIONS = 5;

    private const MIN_DAYS = 14;

    /** @return array<string, mixed> */
    public function evaluate(User $user, ?Carbon $now = null): array
    {
        $now ??= now();
        $until = $user->deload_until ? Carbon::parse($user->deload_until)->endOfDay() : null;
        if ($until && $until->gte($now)) {
            return ['deload_until' => $until->toDateString(), 'suggest_deload' => false, 'stalled' => [], 'message' => null];
        }

        $stalled = $this->stalled($user, $now, $until);
        // Un solo ejercicio frenado es normal; varios, o uno al límite, indican fatiga.
        $suggest = count($stalled) >= 2
            || collect($stalled)->contains(fn ($s) => $s['avg_rir'] !== null && $s['avg_rir'] <= 0.5);

        $names = collect($stalled)->pluck('name')->take(3)->join(', ', ' y ');

        return [
            'deload_until' => null,
            'suggest_deload' => $suggest,
            'stalled' => $stalled,
            'message' => $suggest
                ? "No subes en {$names} desde hace 3 sesiones o más. Una semana más ligera te ayuda a recuperarte y volver a progresar."
                : null,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function stalled(User $user, Carbon $now, ?Carbon $lastDeload): array
    {
        $from = $now->copy()->subWeeks(8);
        if ($lastDeload && $lastDeload->gt($from)) $from = $lastDeload;

        return WorkoutSetLog::where('user_id', $user->id)
            ->where('logged_at', '>', $from)
            ->where('logged_at', '<=', $now)
            ->where('reps_tracked', true)
            ->where('reps_done', '>', 0)
            ->where('weight_kg', '>', 0)
            ->whereNotNull('routine_log_id')
            ->with('exercise:id,name')
            ->orderBy('routine_log_id')
            ->get()
            ->groupBy('exercise_id')
            ->map(function ($sets) use ($now) {
                $sessions = $sets->groupBy('routine_log_id')->map(fn ($s) => [
                    'at' => $s->first()->logged_at,
                    // Fuerza estimada (Epley) de la mejor serie.
                    'best' => $s->max(fn ($x) => $x->weight_kg * (1 + min($x->reps_done, 15) / 30)),
                    'rir' => $s->whereNotNull('rir')->avg('rir'),
                ])->values();

                if ($sessions->count() < self::MIN_SESSIONS) return null;
                if ($sessions->first()['at']->diffInDays($sessions->last()['at']) < self::MIN_DAYS) return null;
                // Si lleva dos semanas sin hacerlo ya no es un estancamiento.
                if ($sessions->last()['at']->diffInDays($now) > 14) return null;

                $recent = $sessions->take(-3);
                $before = $sessions->slice(0, -3)->max('best');
                if ($recent->max('best') > $before * 1.005) return null;

                $rir = $recent->whereNotNull('rir')->avg('rir');

                return [
                    'exercise_id' => $sets->first()->exercise_id,
                    'name' => $sets->first()->exercise?->name ?? 'Ejercicio',
                    'avg_rir' => $rir === null ? null : round($rir, 1),
                ];
            })
            ->filter()->values()->all();
    }
}
