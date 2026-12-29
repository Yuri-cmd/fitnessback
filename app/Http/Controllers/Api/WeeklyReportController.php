<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\WeeklySummary;
use Illuminate\Http\Request;

class WeeklyReportController extends Controller
{
    public function show(Request $request, WeeklySummary $summary)
    {
        $user = $request->user();
        $week = $summary->lastWeek($user);
        $history = $user->weeklyReports()->orderByDesc('week_start')->limit(12)->get();
        $report = $history->first(fn ($r) => $r->week_start->toDateString() === $week->toDateString());

        return response()->json([
            'week_start' => $week->toDateString(),
            'available' => $report !== null || WeeklySummary::hasActivity($summary->stats($user, $week)),
            'report' => $report,
            'history' => $history->reject(fn ($r) => $r->is($report))->values(),
        ]);
    }

    public function store(Request $request, WeeklySummary $summary)
    {
        $user = $request->user();
        $week = $summary->lastWeek($user);
        $existing = $user->weeklyReports()->whereDate('week_start', $week->toDateString())->first();
        if ($existing) return response()->json($existing);

        $stats = $summary->stats($user, $week);
        if (! WeeklySummary::hasActivity($stats)) {
            return response()->json(['message' => 'La semana pasada no tiene registros para resumir.'], 422);
        }

        $analysis = $summary->analyze($user, $stats);
        // Otra petición pudo terminar antes: se conserva la primera.
        $report = $user->weeklyReports()->whereDate('week_start', $week->toDateString())->first()
            ?? $user->weeklyReports()->create([
                'week_start' => $week->toDateString(),
                'stats' => $stats,
                'analysis' => $analysis,
            ]);

        return response()->json($report, 201);
    }
}
