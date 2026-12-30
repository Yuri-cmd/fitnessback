<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\UserStreak;
use App\Services\UserClock;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StreakController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $streak = UserStreak::of($user);

        return response()->json([
            'workout_streak' => $streak->workoutStreakOn(UserClock::now($user)),
            'water_streak' => $streak->water_streak,
            'best_workout_streak' => $streak->best_workout_streak,
            'best_water_streak' => $streak->best_water_streak,
            'last_workout_date' => $streak->last_workout_date?->toDateString(),
            'training_days' => $user->notificationSetting?->training_days ?? [],
        ]);
    }
}
