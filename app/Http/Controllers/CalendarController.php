<?php

namespace App\Http\Controllers;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\Workout;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\View\View;

class CalendarController extends Controller
{
    public function index(Request $request): View
    {
        $userId = $request->user()->id;

        $monthParam = (string) $request->input('month', now()->format('Y-m'));
        try {
            $currentMonth = Carbon::createFromFormat('Y-m', $monthParam)->startOfMonth();
        } catch (\Throwable) {
            $currentMonth = now()->startOfMonth();
        }

        $gridStart = $currentMonth->copy()->startOfWeek(Carbon::MONDAY);
        $gridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);

        // Один запрос в TiDB: получаем и завершённые, и запланированные тренировки
        $workouts = Workout::query()
            ->select(['id', 'routine_id', 'title', 'status', 'started_at', 'notify_at', 'notified_at', 'duration_seconds', 'total_volume'])
            ->where('user_id', $userId)
            ->whereIn('status', ['completed', 'scheduled'])
            ->whereBetween('started_at', [$gridStart, $gridEnd])
            ->orderBy('started_at')
            ->get();

        $eventsByDate = [];

        foreach ($workouts as $w) {
            $dateKey = $w->started_at->format('Y-m-d');

            if ($w->status === 'completed') {
                $eventsByDate[$dateKey][] = [
                    'type' => 'completed',
                    'id' => $w->id,
                    'title' => $w->title,
                    'time' => $w->started_at->format('H:i'),
                    'duration_min' => (int) floor($w->duration_seconds / 60),
                    'volume' => (float) $w->total_volume,
                    'url' => route('workouts.show', $w),
                ];
            } else {
                $eventsByDate[$dateKey][] = [
                    'type' => 'scheduled',
                    'id' => $w->id,
                    'title' => $w->title,
                    'time' => $w->started_at->format('H:i'),
                    'has_reminder' => $w->notify_at !== null,
                    'notified' => $w->notified_at !== null,
                    'start_url' => $w->routine_id ? route('calendar.start', $w) : null,
                    'delete_url' => route('calendar.destroy', $w),
                ];
            }
        }

        $days = [];
        $cursor = $gridStart->copy();
        while ($cursor->lte($gridEnd)) {
            $dateStr = $cursor->format('Y-m-d');
            $days[] = [
                'date' => $dateStr,
                'day' => $cursor->day,
                'in_month' => $cursor->month === $currentMonth->month,
                'is_today' => $cursor->isToday(),
                'events' => $eventsByDate[$dateStr] ?? [],
            ];
            $cursor->addDay();
        }

        $routines = Routine::query()
            ->where('user_id', $userId)
            ->orderBy('title')
            ->get(['id', 'title']);

        return view('calendar.index', [
            'days' => $days,
            'currentMonth' => $currentMonth,
            'prevMonth' => $currentMonth->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $currentMonth->copy()->addMonth()->format('Y-m'),
            'routines' => $routines,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'routine_id' => ['required', 'integer'],
            'date' => ['required', 'date'],
            'time' => ['required', 'date_format:H:i'],
            'notify_before' => ['nullable', 'integer', 'min:0', 'max:10080'],
        ]);

        $routine = Routine::query()
            ->where('user_id', $request->user()->id)
            ->findOrFail($validated['routine_id']);

        $scheduledAt = Carbon::parse($validated['date'].' '.$validated['time']);
        $notifyAt = isset($validated['notify_before']) && $validated['notify_before'] !== ''
            ? $scheduledAt->copy()->subMinutes((int) $validated['notify_before'])
            : null;

        Workout::create([
            'user_id' => $request->user()->id,
            'routine_id' => $routine->id,
            'title' => $routine->title,
            'status' => 'scheduled',
            'started_at' => $scheduledAt,
            'notify_at' => $notifyAt,
            'items' => [],
        ]);

        return back()->with('status', 'Тренировка запланирована на '.$scheduledAt->format('d.m.Y в H:i'));
    }

    public function start(Request $request, Workout $workout): RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id || $workout->status !== 'scheduled', 403);

        $existing = Workout::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->first();

        if ($existing) {
            return redirect()->route('workouts.active', $existing);
        }

        /** @var Routine|null $routine */
        $routine = Routine::with('items.exerciseable')
            ->where('user_id', $request->user()->id)
            ->find($workout->routine_id);

        if (! $routine) {
            return back()->with('status', 'Шаблон для этой тренировки был удалён');
        }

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

        $workout->update([
            'status' => 'in_progress',
            'version' => 1,
            'started_at' => now(),
            'items' => $items,
            'processed_ops' => [],
        ]);

        Cache::store('file')->put("user:{$request->user()->id}:active_workout_meta", [
            'id' => $workout->id,
            'started_at_ts' => $workout->started_at->timestamp,
        ], 3600);

        return redirect()->route('workouts.active', $workout);
    }

    public function destroy(Request $request, Workout $workout): RedirectResponse
    {
        abort_if($workout->user_id !== $request->user()->id || $workout->status !== 'scheduled', 403);
        $workout->delete();

        return back()->with('status', 'Запланированная тренировка удалена');
    }
}
