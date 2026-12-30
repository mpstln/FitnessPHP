<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserStat;
use App\Models\Workout;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $activeWorkout = Workout::query()
            ->where('user_id', $userId)
            ->where('status', 'in_progress')
            ->latest('started_at')
            ->first();

        $routines = Routine::query()
            ->where('user_id', $userId)
            ->withCount('items')
            ->latest()
            ->get();

        $recentWorkouts = Workout::query()
            ->where('user_id', $userId)
            ->where('status', 'completed')
            ->latest('started_at')
            ->limit(10)
            ->get();

        $monthStat = UserStat::query()
            ->where('user_id', $userId)
            ->where('period', now()->format('Y-m'))
            ->first();

        return view('dashboard', [
            'activeWorkout' => $activeWorkout,
            'routines' => $routines,
            'recentWorkouts' => $recentWorkouts,
            'monthlyMuscles' => $monthStat?->muscle_stats ?? [],
            'monthlyVolume' => (float) ($monthStat?->total_volume ?? 0),
            'monthlyCount' => (int) ($monthStat?->workouts_count ?? 0),
            'muscleLabels' => Exercise::muscleLabels(),
        ]);
    }
}
