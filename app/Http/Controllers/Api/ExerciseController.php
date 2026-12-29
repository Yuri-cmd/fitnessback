<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExerciseBase;
use App\Services\ExerciseCatalog;
use App\Services\TrainingStatus;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;

class ExerciseController extends Controller
{
    public function index(Request $request, ExerciseCatalog $catalog)
    {
        return response()->json($catalog->forUser($request->user()));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'muscle_group' => 'nullable|string',
        ]);

        $exercise = ExerciseBase::create($validated);

        return response()->json($exercise, 201);
    }

    public function update(Request $request, ExerciseBase $exercise)
    {
        $validated = $request->validate([
            'name' => 'required|string',
            'muscle_group' => 'nullable|string',
        ]);

        $exercise->update($validated);

        return response()->json($exercise);
    }

    public function lastWeights(Request $request)
    {
        $ids = array_filter((array) $request->query('ids', []), 'is_numeric');
        if (empty($ids)) return response()->json((object) []);

        $weights = \App\Models\WorkoutSetLog::where('user_id', $request->user()->id)
            ->whereIn('exercise_id', $ids)
            ->where('weight_kg', '>', 0)
            ->orderByDesc('logged_at')
            ->get(['exercise_id', 'weight_kg'])
            ->unique('exercise_id')
            ->mapWithKeys(fn($log) => [(string) $log->exercise_id => (float) $log->weight_kg]);

        return response()->json($weights);
    }

    /**
     * Series efectivas de la última sesión de cada ejercicio, para que la app
     * sugiera la carga de hoy. { "12": { "date": "...", "sets": [...] } }
     */
    public function lastSessions(Request $request)
    {
        $ids = array_slice(array_values(array_filter((array) $request->query('ids', []), 'is_numeric')), 0, 50);
        if (empty($ids)) return response()->json((object) []);

        $userId = $request->user()->id;

        // Última sesión (routine_log) con peso registrado por ejercicio.
        $latest = \App\Models\WorkoutSetLog::where('user_id', $userId)
            ->whereIn('exercise_id', $ids)
            ->whereNotNull('routine_log_id')
            ->where('weight_kg', '>', 0)
            // La semana de descarga usa menos peso a propósito: no sirve de referencia.
            ->when($request->user()->deload_until, fn ($q, $until) => $q->where(fn ($w) => $w
                ->where('logged_at', '>', Carbon::parse($until)->endOfDay())
                ->orWhere('logged_at', '<', Carbon::parse($until)->subDays(TrainingStatus::DELOAD_DAYS - 1)->startOfDay())))
            ->selectRaw('exercise_id, MAX(routine_log_id) as routine_log_id')
            ->groupBy('exercise_id')
            ->pluck('routine_log_id', 'exercise_id');

        if ($latest->isEmpty()) return response()->json((object) []);

        $sets = \App\Models\WorkoutSetLog::where('user_id', $userId)
            ->whereIn('routine_log_id', $latest->values()->unique())
            ->whereIn('exercise_id', $latest->keys())
            ->orderBy('set_number')
            ->get(['exercise_id', 'routine_log_id', 'set_number', 'reps_done', 'reps_tracked', 'rir', 'weight_kg', 'logged_at']);

        $result = [];
        foreach ($latest as $exerciseId => $logId) {
            $mine = $sets->filter(fn($s) => $s->exercise_id == $exerciseId && $s->routine_log_id == $logId)->values();
            if ($mine->isEmpty()) continue;
            $result[(string) $exerciseId] = [
                'date' => $mine->first()->logged_at?->toIso8601String(),
                'sets' => $mine->map(fn($s) => [
                    'set_number'   => (int) $s->set_number,
                    'reps'         => (int) $s->reps_done,
                    'reps_tracked' => (bool) $s->reps_tracked,
                    'rir'          => $s->rir,
                    'weight_kg'    => (float) $s->weight_kg,
                ])->all(),
            ];
        }

        return response()->json((object) $result);
    }
}
