<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\FavoriteMeal;
use App\Models\MealLog;
use App\Services\UserClock;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** Comidas favoritas y frecuentes: se registran con un toque, sin usar la IA. */
class QuickMealController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $favorites = $user->favoriteMeals()->orderBy('name')->get();
        $names = $favorites->map(fn ($f) => Str::lower($f->name));

        $frequent = $user->mealLogs()
            ->whereDate('meal_date', '>=', now()->subDays(60)->toDateString())
            ->orderByDesc('id')
            ->get()
            ->groupBy(fn (MealLog $m) => Str::lower($m->name))
            ->filter(fn ($meals, $name) => $meals->count() >= 2 && ! $names->contains($name))
            ->sortByDesc(fn ($meals) => $meals->count())
            ->take(8)
            ->map(fn ($meals) => [
                ...$meals->first()->only(['id', 'name', 'meal_type', 'calories', 'protein_g', 'carbs_g', 'fat_g']),
                'times' => $meals->count(),
            ])
            ->values();

        return response()->json(['favorites' => $favorites, 'frequent' => $frequent]);
    }

    public function storeFavorite(Request $request)
    {
        $data = $request->validate(['meal_id' => 'required|integer']);
        $meal = $request->user()->mealLogs()->findOrFail($data['meal_id']);

        $favorite = $request->user()->favoriteMeals()->updateOrCreate(
            ['name' => mb_substr($meal->name, 0, 120)],
            $this->nutrition($meal) + ['meal_type' => $meal->meal_type],
        );

        return response()->json($favorite, 201);
    }

    public function destroyFavorite(Request $request, FavoriteMeal $favorite)
    {
        abort_unless($favorite->user_id === $request->user()->id, 404);
        $favorite->delete();

        return response()->json(['message' => 'Quitada de favoritas']);
    }

    public function log(Request $request)
    {
        $data = $request->validate([
            'favorite_id' => 'required_without:meal_id|integer',
            'meal_id' => 'required_without:favorite_id|integer',
            'meal_type' => 'required|in:breakfast,lunch,dinner,snack',
            'date' => 'nullable|date_format:Y-m-d',
        ]);

        $user = $request->user();
        $source = isset($data['favorite_id'])
            ? $user->favoriteMeals()->findOrFail($data['favorite_id'])
            : $user->mealLogs()->findOrFail($data['meal_id']);

        $meal = $user->mealLogs()->create([
            ...$this->nutrition($source),
            'name' => $source->name,
            'meal_type' => $data['meal_type'],
            'meal_date' => $data['date'] ?? UserClock::now($user)->toDateString(),
            // La opinión de la IA dependía de aquel día: no se copia.
            'feedback' => '',
        ]);

        return response()->json($meal, 201);
    }

    /** @return array<string, mixed> */
    private function nutrition(MealLog|FavoriteMeal $source): array
    {
        return [
            ...$source->only(['calories', 'protein_g', 'carbs_g', 'fat_g', 'score', 'verdict']),
            'items' => $source->items ?? [],
        ];
    }
}
