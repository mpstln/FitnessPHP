<?php

namespace App\Http\Controllers;

use App\Jobs\SyncWorkoutToIntervalsJob;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\UserStat;
use App\Models\Workout;
use App\Services\IntervalsIcuService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WorkoutController extends Controller
{
    public function start(Request $request, Routine $routine): RedirectResponse|JsonResponse
    {
        abort_if($routine->user_id !== $request->user()->id, 403);

        $existing = Workout::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->first();

        if ($existing) {
            if ($request->boolean('force')) {
                $existing->delete();
                Cache::store('file')->forget("user:{$request->user()->id}:active_workout_meta");
            } else {
                return $request->wantsJson()
                    ? response()->json(['redirect_url' => route('workouts.active', $existing)])
                    : redirect()->route('workouts.active', $existing);
            }
        }

        $routine->load('items.exerciseable');

        $baseIds = $routine->items
            ->where('exerciseable_type', Exercise::class)
            ->pluck('exerciseable_id');

        $overrides = UserExerciseOverride::query()
            ->where('user_id', $request->user()->id)
            ->whereIn('exercise_id', $baseIds)
            ->get()
            ->keyBy('exercise_id');

        $items = $routine->items->map(function ($item, int $idx) use ($overrides) {
            $ex = $item->exerciseable;
            $isCustom = $ex instanceof UserExercise;
            $resolved = $isCustom ? null : UserExerciseOverride::resolveFor($ex, $overrides->get($ex->id));

            $sets = collect($item->sets ?: [
                ['weight' => 20, 'reps' => 10, 'duration' => '01:00', 'distance' => 1.0],
            ])->map(fn (array $s) => [
                'weight' => (float) ($s['weight'] ?? 0),
                'reps' => (int) ($s['reps'] ?? 0),
                'duration' => (string) ($s['duration'] ?? '01:00'),
                'distance' => (float) ($s['distance'] ?? 0),
                'completed' => false,
            ])->values()->all();

            return [
                'uid' => (string) Str::uuid(),
                'routine_item_id' => $item->id,
                'exercise_type' => $isCustom ? 'custom' : 'base',
                'exercise_id' => $ex->id,
                'name' => $isCustom ? $ex->name : $resolved['name_ru'],
                'short_name' => $isCustom ? $ex->short_name : $resolved['short_name_ru'],
                'preview_url' => $isCustom ? $ex->preview_url : $resolved['preview_url'],
                'primary_muscle' => $isCustom ? $ex->primary_muscle : $resolved['primary_muscle'],
                'secondary_muscles' => $isCustom ? ($ex->secondary_muscles ?? []) : $resolved['secondary_muscles'],
                'metric_type' => $item->metric_type ?? 'weight_reps',
                'feeling' => $item->feeling ?? '',
                'rest_seconds' => $item->rest_seconds ?? 90,
                'notes' => $item->notes ?? '',
                'sets' => $sets,
                'expanded' => $idx === 0,
            ];
        })->values()->all();

        $workout = Workout::create([
            'user_id' => $request->user()->id,
            'routine_id' => $routine->id,
            'title' => $routine->title,
            'status' => 'in_progress',
            'started_at' => now(),
            'items' => $items,
        ]);

        Cache::store('file')->put("user:{$request->user()->id}:active_workout_meta", [
            'id' => $workout->id,
            'started_at_ts' => $workout->started_at->timestamp,
        ], 3600);

        return $request->wantsJson()
            ? response()->json(['redirect_url' => route('workouts.active', $workout)])
            : redirect()->route('workouts.active', $workout);
    }

    public function active(Request $request, Workout $workout): View|RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            return redirect()->route('workouts.show', $workout);
        }

        return view('workouts.active', [
            'workout' => $workout,
            'muscles' => Exercise::muscleLabels(),
            'equipments' => Exercise::equipmentLabels(),
        ]);
    }

    public function sync(Request $request, Workout $workout): JsonResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            return response()->json([
                'status' => 'completed',
                'redirect_url' => route('workouts.show', $workout),
            ]);
        }

        if ($request->isMethod('GET')) {
            return response()->json([
                'status' => $workout->status,
                'started_at_ts' => $workout->started_at->timestamp,
                'updated_at_ts' => $workout->updated_at->timestamp,
                'items' => $workout->items,
            ]);
        }

        $validated = $request->validate([
            'items' => ['required', 'array'],
        ]);

        $workout->update([
            'items' => $validated['items'],
        ]);

        return response()->json([
            'status' => 'in_progress',
            'updated_at_ts' => $workout->updated_at->timestamp,
        ]);
    }

    public function finish(Request $request, Workout $workout): JsonResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'items' => ['required', 'array'],
            'update_routine' => ['boolean'],
        ]);

        $items = $validated['items'];
        $muscleStats = [];
        $totalVolume = 0.0;

        foreach ($items as $item) {
            $completedSets = collect($item['sets'] ?? [])->filter(fn (array $s) => ! empty($s['completed']));
            $count = $completedSets->count();

            if ($count === 0) {
                continue;
            }

            if (($item['metric_type'] ?? 'weight_reps') === 'weight_reps') {
                foreach ($completedSets as $set) {
                    $totalVolume += ((float) ($set['weight'] ?? 0)) * ((int) ($set['reps'] ?? 0));
                }
            }

            $primary = $item['primary_muscle'] ?? null;
            if ($primary) {
                $muscleStats[$primary] = round(($muscleStats[$primary] ?? 0) + $count, 1);
            }

            foreach ($item['secondary_muscles'] ?? [] as $sec) {
                $muscleStats[$sec] = round(($muscleStats[$sec] ?? 0) + $count * 0.5, 1);
            }
        }

        $finishedAt = now();
        $duration = max(1, (int) $workout->started_at->diffInSeconds($finishedAt));

        $workout->update([
            'status' => 'completed',
            'finished_at' => $finishedAt,
            'duration_seconds' => $duration,
            'total_volume' => $totalVolume,
            'items' => $items,
            'muscle_stats' => $muscleStats,
        ]);

        UserStat::recordWorkout($workout, 1);

        if ($request->user()->intervals_athlete_id && $request->user()->intervals_api_key) {
            try {
                app(IntervalsIcuService::class)->uploadWorkout($workout);
            } catch (\Throwable) {
                SyncWorkoutToIntervalsJob::dispatch($workout->id);
            }
        }

        Cache::store('file')->forget("user:{$request->user()->id}:active_workout_meta");

        if (! empty($validated['update_routine']) && $workout->routine_id) {
            /** @var Routine|null $routine */
            $routine = Routine::with('items')->find($workout->routine_id);
            if ($routine) {
                foreach ($items as $item) {
                    if (! empty($item['routine_item_id'])) {
                        $rItem = $routine->items->firstWhere('id', $item['routine_item_id']);
                        if ($rItem) {
                            $cleanSets = array_map(fn (array $s) => [
                                'weight' => $s['weight'] ?? 0,
                                'reps' => $s['reps'] ?? 0,
                                'duration' => $s['duration'] ?? '01:00',
                                'distance' => $s['distance'] ?? 0,
                                'completed' => false,
                            ], $item['sets'] ?? []);

                            $rItem->update([
                                'metric_type' => $item['metric_type'] ?? $rItem->metric_type,
                                'feeling' => $item['feeling'] ?? null,
                                'sets' => $cleanSets,
                                'rest_seconds' => $item['rest_seconds'] ?? $rItem->rest_seconds,
                                'notes' => $item['notes'] ?? $rItem->notes,
                            ]);
                        }
                    }
                }
            }
        }

        return response()->json([
            'redirect_url' => route('workouts.show', $workout),
        ]);
    }

    public function show(Request $request, Workout $workout): View
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        return view('workouts.show', [
            'workout' => $workout,
            'muscles' => Exercise::muscleLabels(),
        ]);
    }

    public function destroy(Request $request, Workout $workout): RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            UserStat::recordWorkout($workout, -1);
        } else {
            Cache::store('file')->forget("user:{$request->user()->id}:active_workout_meta");
        }

        $workout->delete();

        return redirect()->route('dashboard')->with('status', 'Тренировка удалена');
    }

    public function download(Request $request, Workout $workout, IntervalsIcuService $intervals): Response
    {
        abort_if($workout->user_id !== $request->user()->id || $workout->status !== 'completed', 403);

        $tcx = $intervals->buildTcx($workout);
        $date = $workout->started_at->format('Y-m-d');
        $filename = "workout_{$date}_{$workout->id}.tcx";

        return response($tcx, 200, [
            'Content-Type' => 'application/vnd.garmin.tcx+xml',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function syncIntervals(Request $request, Workout $workout, IntervalsIcuService $intervals): RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id || $workout->status !== 'completed', 403);

        if (empty($request->user()->intervals_athlete_id) || empty($request->user()->intervals_api_key)) {
            return back()->with('status', 'Укажите Athlete ID и API Key от Intervals.icu в настройках профиля.');
        }

        try {
            $intervals->uploadWorkout($workout);

            return back()->with('status', 'Тренировка успешно отправлена в Intervals.icu');
        } catch (\Throwable $e) {
            return back()->with('status', 'Ошибка отправки в Intervals.icu: '.$e->getMessage());
        }
    }
}
