<?php

namespace App\Services;

use App\Models\ExerciseBase;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Limpia el catálogo de ejercicios y le añade técnica y alternativas. */
class ExerciseCatalog
{
    private const EQUIPMENT = [
        'machine' => '/maquina|prensa|pec (deck|fly)|smith|multipower|hack|leg (ext|press|curl)|extension de (piernas|cuadriceps)|femoral|abduc|aduc|remo t|caminadora|pantorrilla|talones/',
        'cable' => '/polea|soga|jalon|remo bajo|remo sentado|face pull|extension (de tricep|unilateral)/',
        'dumbbell' => '/mancuerna|goblet|arnold|elevacion(es)? (lat|frontal)|pajaros|martillo|concentrado|kickback|copa|bulgara|cuban|serrucho|zancadas|lunges|curl biceps|curl de biceps|y raise|press h\.|press unilateral/',
        'bodyweight' => '/flexiones|push up|fondos|dominadas|plancha|crunch|elevaciones de pierna|superman|puente|invertido|wall sit|step up|saltos|sprints|hollow|dead bug|ab wheel|mountain|russian|handstand|hiperextension/',
    ];

    /** Catálogo visible para el usuario, sin repetidos. */
    public function forUser(User $user): Collection
    {
        $used = DB::table('routine_exercise')
            ->join('routines', 'routines.id', '=', 'routine_exercise.routine_id')
            ->where('routines.user_id', $user->id)
            ->pluck('routine_exercise.exercise_id')
            ->merge(DB::table('workout_set_logs')->where('user_id', $user->id)->distinct()->pluck('exercise_id'))
            ->flip();

        $visible = ExerciseBase::orderBy('id')->get()
            ->groupBy(fn (ExerciseBase $e) => self::key($e->name))
            ->flatMap(function (Collection $same) use ($used) {
                // Se conservan los que el usuario ya usa; si no usa ninguno, basta el original.
                $mine = $same->filter(fn ($e) => $used->has($e->id));

                return $mine->isNotEmpty() ? $mine : [$same->first()];
            })
            ->values();

        $patterns = $visible->mapWithKeys(fn ($e) => [$e->id => self::pattern($e->name)]);

        return $visible->map(function (ExerciseBase $e) use ($visible, $patterns) {
            $pattern = $patterns[$e->id];
            $equipment = self::equipment($e->name);
            $technique = $pattern ? config("exercise_technique.{$pattern}") : null;

            return [
                'id' => $e->id,
                'name' => trim($e->name),
                'muscle_group' => self::muscle($e->muscle_group),
                'equipment' => $equipment,
                'video_url' => $e->video_url,
                'technique' => $technique ? [
                    'label' => $technique['label'],
                    'steps' => $technique['steps'],
                    'mistakes' => $technique['mistakes'],
                ] : null,
                'alternatives' => $pattern ? $this->alternatives($e, $visible, $patterns) : [],
            ];
        });
    }

    /**
     * Otras formas de trabajar lo mismo, variando el equipo: sirven cuando el tuyo está ocupado.
     *
     * @return int[]
     */
    private function alternatives(ExerciseBase $exercise, Collection $visible, Collection $patterns): array
    {
        $pattern = $patterns[$exercise->id];
        $equipment = self::equipment($exercise->name);
        // Mismo movimiento con otro equipo, luego movimientos parecidos y al final el mismo equipo.
        $order = array_flip([$pattern, ...config("exercise_technique.{$pattern}.related", [])]);
        $rank = fn ($o) => $patterns[$o->id] === $pattern && self::equipment($o->name) === $equipment
            ? 99 : $order[$patterns[$o->id]];

        return $visible
            ->filter(fn ($o) => isset($order[$patterns[$o->id] ?? '']) && self::key($o->name) !== self::key($exercise->name))
            ->sortBy($rank)
            ->unique(fn ($o) => $patterns[$o->id].self::equipment($o->name))
            ->take(5)->pluck('id')->values()->all();
    }

    public static function normalize(string $name): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($name))));
    }

    /** Nombre sin el sufijo "(2)" o "(3)" de los registros repetidos. */
    public static function key(string $name): string
    {
        return trim(preg_replace('/\s*\(\d\)$/', '', self::normalize($name)));
    }

    public static function pattern(string $name): ?string
    {
        $normalized = self::normalize($name);
        foreach (config('exercise_technique') as $key => $pattern) {
            if (preg_match($pattern['match'], $normalized)) return $key;
        }

        return null;
    }

    public static function equipment(string $name): string
    {
        $normalized = self::normalize($name);
        foreach (self::EQUIPMENT as $key => $regex) {
            if (preg_match($regex, $normalized)) return $key;
        }

        return 'barbell';
    }

    /** Agrupa los nombres de músculos que se guardaron de formas distintas. */
    public static function muscle(?string $group): ?string
    {
        if (! $group) return $group;
        $g = self::normalize($group);

        return match (true) {
            str_starts_with($g, 'hombro') => 'Hombros',
            str_starts_with($g, 'espalda') => 'Espalda',
            (bool) preg_match('/^(pierna|cuadriceps|femoral|gluteo|pantorrilla)/', $g) => 'Piernas',
            str_starts_with($g, 'abdom') => 'Core',
            default => trim($group),
        };
    }
}
