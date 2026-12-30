<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\UserStreak;
use App\Services\UserClock;
use Illuminate\Http\Request;

class WaterLogController extends Controller
{
    private const ML_PER_GLASS = 250;

    public function index(Request $request)
    {
        return response()->json($this->summary($request->user()));
    }

    public function store(Request $request)
    {
        $request->validate([
            'glasses' => 'required|integer|min:1|max:10',
        ]);

        $user = $request->user();
        $user->waterLogs()->create([
            'amount_ml' => $request->glasses * self::ML_PER_GLASS,
            'logged_at' => now(),
        ]);

        $summary = $this->summary($user);
        if ($summary['goal_reached']) {
            $streak = $user->streak ?? UserStreak::firstOrCreate(['user_id' => $user->id]);
            $streak->countDay('water', UserClock::now($user));
            $streak->save();
        }

        return response()->json($summary, 201);
    }

    /** Elimina el último vaso registrado hoy. */
    public function destroy(Request $request)
    {
        $user = $request->user();
        $last = $user->waterLogs()
            ->whereBetween('logged_at', UserClock::today($user))
            ->latest('logged_at')
            ->first();

        if (! $last) {
            return response()->json(['message' => 'No hay registros hoy'], 404);
        }
        $last->delete();

        return response()->json($this->summary($user));
    }

    /** @return array<string, mixed> */
    private function summary(User $user): array
    {
        $goalGlasses = $user->notificationSetting?->water_goal_glasses ?? 8;
        $totalMl = (int) $user->waterLogs()->whereBetween('logged_at', UserClock::today($user))->sum('amount_ml');
        $glasses = intdiv($totalMl, self::ML_PER_GLASS);

        return [
            'date' => UserClock::now($user)->toDateString(),
            'total_ml' => $totalMl,
            'glasses' => $glasses,
            'goal_glasses' => $goalGlasses,
            'goal_reached' => $glasses >= $goalGlasses,
        ];
    }
}
