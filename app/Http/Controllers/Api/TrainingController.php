<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ExerciseBase;
use App\Services\ExerciseCatalog;
use App\Services\TrainingStatus;
use App\Services\UserClock;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TrainingController extends Controller
{
    public function programs()
    {
        return response()->json(collect(config('programs'))->map(fn (array $p, string $key) => [
            'key' => $key,
            ...collect($p)->except('routines')->all(),
            'routines' => collect($p['routines'])->map(fn (array $exercises, string $name) => [
                'name' => $name,
                'exercises' => array_map(fn ($e) => [
                    'name' => $e[0], 'sets' => $e[1], 'reps' => $e[2], 'reps_max' => $e[3],
                ], $exercises),
            ])->values(),
        ])->values());
    }

    /** Crea las rutinas del programa. Las que ya existen activas no se repiten. */
    public function addProgram(Request $request, string $program)
    {
        $config = config('programs')[$program] ?? null;
        abort_unless($config, 404);

        $user = $request->user();
        $ids = $this->exerciseIds($config['routines']);

        $created = DB::transaction(function () use ($user, $config, $ids) {
            $existing = $user->routines()->whereNull('archived_at')->pluck('name');
            $created = [];
            foreach ($config['routines'] as $name => $exercises) {
                if ($existing->contains($name)) continue;

                $routine = $user->routines()->create(['name' => $name]);
                foreach ($exercises as $i => [$exercise, $sets, $reps, $repsMax, $rest]) {
                    $routine->exercises()->attach($ids[$exercise], [
                        'sets' => $sets,
                        'reps' => $reps,
                        'reps_max' => $repsMax,
                        // Series de aproximación en el primer ejercicio, el más pesado.
                        'warmup_sets' => $i === 0 ? 2 : 0,
                        'warmup_reps' => $i === 0 ? '8-10' : null,
                        'sort_order' => $i,
                        'rest_seconds' => $rest,
                    ]);
                }
                $created[] = $routine->load('exercises');
            }

            return $created;
        });

        return response()->json([
            'created' => $created,
            'training_days' => $config['training_days'],
        ], $created ? 201 : 200);
    }

    public function status(Request $request, TrainingStatus $status)
    {
        return response()->json($status->evaluate($request->user()));
    }

    public function startDeload(Request $request, TrainingStatus $status)
    {
        $user = $request->user();
        $until = UserClock::now($user)->addDays(TrainingStatus::DELOAD_DAYS - 1)->toDateString();
        $user->forceFill(['deload_until' => $until])->save();

        return response()->json($status->evaluate($user));
    }

    public function endDeload(Request $request, TrainingStatus $status)
    {
        $user = $request->user();
        $user->forceFill(['deload_until' => UserClock::now($user)->subDay()->toDateString()])->save();

        return response()->json($status->evaluate($user));
    }

    /**
     * @param  array<string, array<int, array<int, mixed>>>  $routines
     * @return array<string, int>
     */
    private function exerciseIds(array $routines): array
    {
        $names = collect($routines)->flatten(1)->pluck(0)->unique();
        $known = ExerciseBase::orderBy('id')->get(['id', 'name'])
            ->unique(fn ($e) => ExerciseCatalog::key($e->name))
            ->mapWithKeys(fn ($e) => [ExerciseCatalog::key($e->name) => $e->id]);

        return $names->mapWithKeys(fn (string $name) => [
            $name => $known[ExerciseCatalog::key($name)] ?? ExerciseBase::create(['name' => $name])->id,
        ])->all();
    }
}
