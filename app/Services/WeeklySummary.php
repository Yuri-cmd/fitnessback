<?php

namespace App\Services;

use App\Models\User;
use App\Models\WorkoutSetLog;
use Illuminate\Support\Carbon;

/** Reúne los datos de una semana (lunes a domingo) y los resume con la IA. */
class WeeklySummary
{
    private const SYSTEM = 'Eres un entrenador personal con conocimientos de nutrición deportiva. Respondes en español neutro, '
        .'de tú, cercano, concreto y breve. Usa solo los datos entregados y no inventes cifras. No diagnosticas ni '
        .'recomiendas medicamentos, suplementos, ayunos ni dietas extremas. Si faltan datos, dilo y sugiere registrarlos.';

    private const GOALS = ['lose' => 'bajar grasa', 'maintain' => 'mantener el peso', 'gain' => 'ganar masa muscular'];

    public function __construct(private GeminiService $gemini, private TrainingStatus $training) {}

    /** Lunes de la última semana completa, en hora local. */
    public function lastWeek(User $user): Carbon
    {
        return UserClock::now($user)->startOfWeek(Carbon::MONDAY)->subWeek();
    }

    /** @return array<string, mixed> */
    public function stats(User $user, Carbon $weekStart): array
    {
        $previous = $weekStart->copy()->subWeek();
        $weekEnd = $weekStart->copy()->addWeek();
        $current = $this->training($user, $weekStart, $weekEnd);
        $before = $this->training($user, $previous, $weekStart);

        $plan = $user->dietPlans()->latest('id')->first();
        $byDay = $user->mealLogs()
            ->whereDate('meal_date', '>=', $weekStart->toDateString())
            ->whereDate('meal_date', '<', $weekEnd->toDateString())
            ->get()
            ->groupBy(fn ($m) => $m->meal_date->toDateString());

        $weight = $this->averageWeight($user, $weekStart, $weekEnd);
        $weightBefore = $this->averageWeight($user, $previous, $weekStart);

        $muscles = collect($current['muscles'])->keys()->merge(collect($before['muscles'])->keys())->unique()
            ->map(fn ($m) => [
                'muscle' => $m,
                'sets' => $current['muscles'][$m] ?? 0,
                'previous_sets' => $before['muscles'][$m] ?? 0,
            ])->sortByDesc('sets')->values()->all();

        return [
            'workouts' => $current['workouts'],
            'previous_workouts' => $before['workouts'],
            'planned_days' => count($user->notificationSetting?->training_days ?? []) ?: null,
            'volume_kg' => $current['volume'],
            'previous_volume_kg' => $before['volume'],
            'avg_rir' => $current['rir'],
            'muscles' => $muscles,
            'weight' => $weight,
            'weight_change' => $weight !== null && $weightBefore !== null ? round($weight - $weightBefore, 1) : null,
            'meal_days' => $byDay->count(),
            'avg_calories' => $byDay->isEmpty() ? null : (int) round($byDay->map->sum('calories')->avg()),
            'avg_protein_g' => $byDay->isEmpty() ? null : (int) round($byDay->map->sum('protein_g')->avg()),
            'target_calories' => $plan?->calories,
            'target_protein_g' => $plan?->protein_g,
        ];
    }

    public static function hasActivity(array $stats): bool
    {
        return $stats['workouts'] > 0 || $stats['meal_days'] > 0 || $stats['weight'] !== null;
    }

    /** @return array<string, mixed> */
    public function analyze(User $user, array $stats): array
    {
        $goal = self::GOALS[$user->dietPlans()->latest('id')->value('goal')] ?? 'mejorar su condición física';
        $status = $this->training->evaluate($user);

        $prompt = "Objetivo del usuario: {$goal}. "
            .'Datos de su última semana (lunes a domingo): '.json_encode($stats, JSON_UNESCAPED_UNICODE).'. '
            .'"muscles" son series efectivas por músculo; entre 10 y 20 por semana es un buen rango para crecer. '
            .'"avg_rir" son repeticiones en reserva: 1 a 3 es lo ideal. "weight" es el promedio de la semana. '
            .'"meal_days" son los días con comidas registradas: con menos de 4, no saques conclusiones de las calorías. '
            .($status['stalled'] ? 'Ejercicios estancados: '.collect($status['stalled'])->pluck('name')->join(', ').'. ' : '')
            .($status['deload_until'] ? 'Está en una semana de descarga. ' : '')
            .'Escribe "headline" (máximo 8 palabras), "summary" (2 o 3 frases que conecten entrenamiento, peso y comida), '
            .'"wins" (1 a 3 logros reales) y "adjustments": 2 o 3 ajustes concretos y medibles para esta semana, del más al menos importante.';

        $result = $this->gemini->json(self::SYSTEM, [['text' => $prompt]], [
            'type' => 'OBJECT',
            'properties' => [
                'headline' => ['type' => 'STRING'],
                'summary' => ['type' => 'STRING'],
                'wins' => ['type' => 'ARRAY', 'items' => ['type' => 'STRING']],
                'adjustments' => ['type' => 'ARRAY', 'items' => [
                    'type' => 'OBJECT',
                    'properties' => [
                        'area' => ['type' => 'STRING', 'enum' => ['training', 'nutrition', 'weight', 'recovery']],
                        'title' => ['type' => 'STRING', 'description' => 'La acción, en máximo 8 palabras'],
                        'detail' => ['type' => 'STRING', 'description' => 'Cómo hacerlo, en una frase'],
                    ],
                    'required' => ['area', 'title', 'detail'],
                ]],
            ],
            'required' => ['headline', 'summary', 'wins', 'adjustments'],
        ]);

        return [
            'headline' => (string) ($result['headline'] ?? 'Tu semana'),
            'summary' => (string) ($result['summary'] ?? ''),
            'wins' => array_slice($result['wins'] ?? [], 0, 3),
            'adjustments' => array_slice($result['adjustments'] ?? [], 0, 3),
        ];
    }

    /** @return array{workouts: int, volume: int, rir: float|null, muscles: array<string, int>} */
    private function training(User $user, Carbon $from, Carbon $to): array
    {
        $range = [UserClock::stored($from), UserClock::stored($to)->subSecond()];
        $sets = WorkoutSetLog::where('user_id', $user->id)
            ->whereBetween('logged_at', $range)
            ->with('exercise:id,muscle_group')
            ->get();
        $rir = $sets->whereNotNull('rir')->avg('rir');

        return [
            'workouts' => $user->routineLogs()->whereBetween('completed_at', $range)->count(),
            'volume' => (int) round($sets->sum(fn ($s) => $s->reps_done * $s->weight_kg)),
            'rir' => $rir === null ? null : round($rir, 1),
            'muscles' => $sets->countBy(fn ($s) => ExerciseCatalog::muscle($s->exercise?->muscle_group) ?? 'Otros')->all(),
        ];
    }

    private function averageWeight(User $user, Carbon $from, Carbon $to): ?float
    {
        $avg = $user->weightLogs()
            ->whereBetween('created_at', [UserClock::stored($from), UserClock::stored($to)->subSecond()])
            ->avg('weight');

        return $avg === null ? null : round((float) $avg, 1);
    }
}
