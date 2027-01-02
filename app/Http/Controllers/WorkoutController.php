<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\UserStat;
use App\Models\Workout;
use App\Services\IntervalsIcuService;
use App\Services\WorkoutSyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WorkoutController extends Controller
{
    public function start(Request $request, Routine $routine, WorkoutSyncService $syncService): RedirectResponse|JsonResponse
    {
        abort_if($routine->user_id !== $request->user()->id, 403);

        $existing = Workout::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->first();

        if ($existing) {
            if ($request->boolean('force')) {
                $existing->delete();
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
            'version' => 1,
            'started_at' => now(),
            'items' => $items,
            'processed_ops' => [],
        ]);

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

    public function command(Request $request, Workout $workout, WorkoutSyncService $syncService): JsonResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            return response()->json([
                'status' => 'completed',
                'redirect_url' => route('workouts.show', $workout),
                'server_ts' => now()->timestamp,
            ]);
        }

        $validated = $request->validate([
            'op_id' => ['required', 'string', 'max:80'],
            'type' => ['required', 'string', 'max:40'],
            'payload' => ['nullable', 'array'],
        ]);

        $state = $syncService->applyCommand(
            $workout,
            $validated['op_id'],
            $validated['type'],
            $validated['payload'] ?? []
        );

        return response()->json($state);
    }

    public function sync(Request $request, Workout $workout, WorkoutSyncService $syncService): JsonResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            return response()->json([
                'status' => 'completed',
                'redirect_url' => route('workouts.show', $workout),
                'server_ts' => now()->timestamp,
            ]);
        }

        if ($request->isMethod('GET')) {
            return response()->json($syncService->formatState($workout));
        }

        $validated = $request->validate([
            'items' => ['required', 'array'],
        ]);

        $workout->update([
            'items' => $validated['items'],
            'version' => ((int) $workout->version) + 1,
        ]);

        return response()->json($syncService->formatState($workout));
    }

    public function finish(Request $request, Workout $workout, WorkoutSyncService $syncService): JsonResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        $validated = $request->validate([
            'items' => ['nullable', 'array'],
            'update_routine' => ['boolean'],
        ]);

        if (! empty($validated['items'])) {
            $workout->items = $validated['items'];
        }

        $syncService->finishWorkout($workout, ! empty($validated['update_routine']));
        session()->flash('status', 'Тренировка завершена');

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

    public function destroy(Request $request, Workout $workout, WorkoutSyncService $syncService): RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id, 403);

        if ($workout->status === 'completed') {
            UserStat::recordWorkout($workout, -1);
            $workout->delete();
        } else {
            $syncService->cancelActiveForUser($request->user()->id, $workout->id);
        }

        return redirect()->route('dashboard')->with('status', 'Тренировка удалена');
    }

    public function activeStatus(Request $request): JsonResponse
    {
        $workout = Workout::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->latest('started_at')
            ->first(['id', 'title', 'started_at']);

        $active = $workout ? [
            'id' => $workout->id,
            'title' => $workout->title,
            'started_at_ts' => $workout->started_at->timestamp,
            'started_at_time' => $workout->started_at->format('H:i'),
            'url' => route('workouts.active', $workout),
        ] : null;

        return response()->json(['active' => $active])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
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
