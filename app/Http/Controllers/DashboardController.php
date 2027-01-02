<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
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

        // Подтягиваем актуальные ссылки на видео/GIF/фото для упражнений в ленте
        $baseIds = [];
        $customIds = [];
        foreach ($recentWorkouts as $w) {
            foreach ($w->items ?? [] as $item) {
                if (($item['exercise_type'] ?? '') === 'custom' && ! empty($item['exercise_id'])) {
                    $customIds[] = (int) $item['exercise_id'];
                } elseif (! empty($item['exercise_id'])) {
                    $baseIds[] = (int) $item['exercise_id'];
                }
            }
        }

        $baseExercises = Exercise::whereIn('id', array_unique($baseIds))->get()->keyBy('id');
        $overrides = UserExerciseOverride::where('user_id', $userId)
            ->whereIn('exercise_id', array_unique($baseIds))
            ->get()
            ->keyBy('exercise_id');
        $customExercises = UserExercise::where('user_id', $userId)
            ->whereIn('id', array_unique($customIds))
            ->get()
            ->keyBy('id');

        foreach ($recentWorkouts as $w) {
            $items = $w->items ?? [];
            foreach ($items as &$item) {
                $eid = (int) ($item['exercise_id'] ?? 0);
                if (($item['exercise_type'] ?? '') === 'custom' && ($cEx = $customExercises->get($eid))) {
                    $item['preview_url'] = $cEx->preview_url;
                } elseif (($bEx = $baseExercises->get($eid))) {
                    $resolved = UserExerciseOverride::resolveFor($bEx, $overrides->get($eid));
                    $item['preview_url'] = $resolved['preview_url'];
                }
            }
            unset($item);
            $w->items = $items;
        }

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
