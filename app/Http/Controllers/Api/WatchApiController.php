<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SyncWorkoutToIntervalsJob;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\UserStat;
use App\Models\Workout;
use App\Services\IntervalsIcuService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WatchApiController extends Controller
{
    /**
     * Обмен одноразового 6-значного кода на постоянный API-ключ с правом watch:sync.
     */
    public function pair(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
            'device' => ['nullable', 'string', 'max:60'],
        ]);

        $cache = Cache::store('file');
        $codeKey = "watch_pair_code:{$validated['code']}";
        $entry = $cache->get($codeKey);

        if (! $entry || empty($entry['user_id'])) {
            return response()->json(['message' => 'Неверный или истёкший код'], 422);
        }

        // Одноразовый код сгорает сразу при успешной привязке
        $cache->forget($codeKey);
        $cache->forget("user_active_watch_code:{$entry['user_id']}");

        $user = User::findOrFail($entry['user_id']);
        $deviceName = trim((string) ($validated['device'] ?? 'HUAWEI WATCH GT 4')) ?: 'HUAWEI WATCH GT 4';

        // Создаём отдельный токен для этих часов, не удаляя другие привязанные часы
        $token = $user->createToken("watch:{$deviceName}", ['watch:sync'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->name,
            'device' => $deviceName,
        ]);
    }

    /**
     * Компактный список шаблонов и упражнений для кэширования на часах GT 4.
     */
    public function routines(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $routines = Routine::query()
            ->where('user_id', $userId)
            ->with('items.exerciseable')
            ->latest()
            ->get();

        $baseIds = $routines->flatMap(fn (Routine $r) => $r->items
            ->where('exerciseable_type', Exercise::class)
            ->pluck('exerciseable_id'))->unique();

        $overrides = UserExerciseOverride::query()
            ->where('user_id', $userId)
            ->whereIn('exercise_id', $baseIds)
            ->get()
            ->keyBy('exercise_id');

        $compact = $routines->map(function (Routine $routine) use ($overrides) {
            return [
                'id' => $routine->id,
                't' => $routine->title,
                'ex' => $routine->items->map(function ($item) use ($overrides) {
                    $ex = $item->exerciseable;
                    $isCustom = $ex instanceof UserExercise;
                    $resolved = $isCustom ? null : UserExerciseOverride::resolveFor($ex, $overrides->get($ex->id));

                    return [
                        'rid' => $item->id,
                        'et' => $isCustom ? 'custom' : 'base',
                        'eid' => $ex->id,
                        'n' => $isCustom ? $ex->short_name : $resolved['short_name_ru'],
                        'pm' => $isCustom ? $ex->primary_muscle : $resolved['primary_muscle'],
                        'sm' => $isCustom ? ($ex->secondary_muscles ?? []) : $resolved['secondary_muscles'],
                        'mt' => $item->metric_type ?? 'weight_reps',
                        'rs' => $item->rest_seconds ?? 90,
                        's' => array_map(fn (array $s) => [
                            'w' => (float) ($s['weight'] ?? 0),
                            'r' => (int) ($s['reps'] ?? 0),
                            'd' => (string) ($s['duration'] ?? '01:00'),
                            'km' => (float) ($s['distance'] ?? 0),
                            'c' => false,
                        ], $item->sets ?: [['weight' => 20, 'reps' => 10]]),
                    ];
                })->values(),
            ];
        })->values();

        return response()->json(['routines' => $compact]);
    }

    /**
     * Проверка текущей активной тренировки (если запущена с сайта или с других часов).
     */
    public function active(Request $request): JsonResponse
    {
        $tokenId = $request->user()->currentAccessToken()?->id;
        $forceSync = $tokenId
            ? (bool) Cache::store('file')->pull("watch_force_sync:{$tokenId}", false)
            : false;

        $workout = Workout::query()
            ->where('user_id', $request->user()->id)
            ->where('status', 'in_progress')
            ->latest('started_at')
            ->first();

        if (! $workout) {
            return response()->json([
                'active' => null,
                'sync' => $forceSync,
            ]);
        }

        return response()->json([
            'sync' => $forceSync,
            'active' => [
                'id' => $workout->id,
                't' => $workout->title,
                'st' => $workout->started_at->timestamp,
                'ut' => $workout->updated_at->timestamp,
                'ex' => array_map(fn (array $item) => [
                    'uid' => $item['uid'],
                    'rid' => $item['routine_item_id'] ?? null,
                    'et' => $item['exercise_type'] ?? 'base',
                    'eid' => $item['exercise_id'] ?? 0,
                    'n' => $item['short_name'] ?? $item['name'],
                    'pm' => $item['primary_muscle'] ?? 'other',
                    'sm' => $item['secondary_muscles'] ?? [],
                    'mt' => $item['metric_type'] ?? 'weight_reps',
                    'rs' => $item['rest_seconds'] ?? 90,
                    's' => array_map(fn (array $s) => [
                        'w' => (float) ($s['weight'] ?? 0),
                        'r' => (int) ($s['reps'] ?? 0),
                        'd' => (string) ($s['duration'] ?? '01:00'),
                        'km' => (float) ($s['distance'] ?? 0),
                        'c' => ! empty($s['completed']),
                    ], $item['sets'] ?? []),
                ], $workout->items ?? []),
            ],
        ]);
    }

    /**
     * Двусторонняя синхронизация с часов (старт, офлайн-пакеты подходов, пульс и завершение).
     */
    public function sync(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'workout_id' => ['nullable', 'integer'],
            'routine_id' => ['nullable', 'integer'],
            'title' => ['required', 'string', 'max:255'],
            'started_at_ts' => ['required', 'integer'],
            'finished' => ['boolean'],
            'update_routine' => ['boolean'],
            'ex' => ['required', 'array'],
            'hr' => ['nullable', 'array'],
        ]);

        $userId = $request->user()->id;

        $workout = ! empty($validated['workout_id'])
            ? Workout::where('user_id', $userId)->find($validated['workout_id'])
            : Workout::where('user_id', $userId)->where('status', 'in_progress')->latest('started_at')->first();

        $startedAt = Carbon::createFromTimestamp($validated['started_at_ts'], config('app.timezone'));

        if (! $workout) {
            $clientStarted = Carbon::createFromTimestamp($validated['started_at_ts'], config('app.timezone'));
            $startedAt = abs(now()->diffInSeconds($clientStarted, false)) > 120 ? now() : $clientStarted;

            $workout = new Workout([
                'user_id' => $userId,
                'routine_id' => $validated['routine_id'] ?? null,
                'title' => $validated['title'],
                'status' => 'in_progress',
                'started_at' => $startedAt,
                'items' => [],
            ]);
        }

        $existingByUid = collect($workout->items ?? [])->keyBy('uid');

        $items = collect($validated['ex'])->map(function (array $wEx, int $idx) use ($existingByUid) {
            $uid = $wEx['uid'] ?? (string) Str::uuid();
            $prev = $existingByUid->get($uid, []);

            return [
                'uid' => $uid,
                'routine_item_id' => $wEx['rid'] ?? ($prev['routine_item_id'] ?? null),
                'exercise_type' => $wEx['et'] ?? ($prev['exercise_type'] ?? 'base'),
                'exercise_id' => $wEx['eid'] ?? ($prev['exercise_id'] ?? 0),
                'name' => $prev['name'] ?? ($wEx['n'] ?? 'Упражнение'),
                'short_name' => $wEx['n'] ?? ($prev['short_name'] ?? 'Упражнение'),
                'preview_url' => $prev['preview_url'] ?? null,
                'primary_muscle' => $wEx['pm'] ?? ($prev['primary_muscle'] ?? 'other'),
                'secondary_muscles' => $wEx['sm'] ?? ($prev['secondary_muscles'] ?? []),
                'metric_type' => $wEx['mt'] ?? ($prev['metric_type'] ?? 'weight_reps'),
                'feeling' => $prev['feeling'] ?? '',
                'rest_seconds' => $wEx['rs'] ?? ($prev['rest_seconds'] ?? 90),
                'notes' => $prev['notes'] ?? '',
                'sets' => array_map(fn (array $s) => [
                    'weight' => (float) ($s['w'] ?? 0),
                    'reps' => (int) ($s['r'] ?? 0),
                    'duration' => (string) ($s['d'] ?? '01:00'),
                    'distance' => (float) ($s['km'] ?? 0),
                    'completed' => ! empty($s['c']),
                ], $wEx['s'] ?? []),
                'expanded' => $prev['expanded'] ?? ($idx === 0),
            ];
        })->values()->all();

        $workout->items = $items;

        if (! empty($validated['hr'])) {
            $hrSamples = array_values(array_filter(array_map('intval', $validated['hr']), fn (int $v) => $v > 30 && $v < 240));
            if (! empty($hrSamples)) {
                $workout->hr_samples = $hrSamples;
                $workout->avg_heart_rate = (int) round(array_sum($hrSamples) / count($hrSamples));
                $workout->max_heart_rate = max($hrSamples);
            }
        }

        if (empty($validated['finished'])) {
            $workout->save();

            Cache::store('file')->put("user:{$userId}:active_workout_meta", [
                'id' => $workout->id,
                'started_at_ts' => $workout->started_at->timestamp,
            ], 3600);

            return response()->json([
                'workout_id' => $workout->id,
                'status' => 'in_progress',
                'st' => $workout->started_at->timestamp,
                'ut' => $workout->updated_at->timestamp,
            ]);
        }
        $muscleStats = [];
        $totalVolume = 0.0;
        foreach ($items as $item) {
            $completedSets = collect($item['sets'])->filter(fn (array $s) => ! empty($s['completed']));
            $count = $completedSets->count();
            if ($count === 0) {
                continue;
            }
            if (($item['metric_type'] ?? 'weight_reps') === 'weight_reps') {
                foreach ($completedSets as $set) {
                    $totalVolume += ((float) $set['weight']) * ((int) $set['reps']);
                }
            }
            if (! empty($item['primary_muscle'])) {
                $muscleStats[$item['primary_muscle']] = round(($muscleStats[$item['primary_muscle']] ?? 0) + $count, 1);
            }
            foreach ($item['secondary_muscles'] ?? [] as $sec) {
                $muscleStats[$sec] = round(($muscleStats[$sec] ?? 0) + $count * 0.5, 1);
            }
        }
        $finishedAt = now();
        $workout->status = 'completed';
        $workout->finished_at = $finishedAt;
        $workout->duration_seconds = max(1, (int) $workout->started_at->diffInSeconds($finishedAt));
        $workout->total_volume = $totalVolume;
        $workout->muscle_stats = $muscleStats;
        $workout->save();
        UserStat::recordWorkout($workout, 1);

        if ($request->user()->intervals_athlete_id && $request->user()->intervals_api_key) {
            try {
                app(IntervalsIcuService::class)->uploadWorkout($workout);
            } catch (\Throwable) {
                SyncWorkoutToIntervalsJob::dispatch($workout->id);
            }
        }

        Cache::store('file')->forget("user:{$userId}:active_workout_meta");
        if (! empty($validated['update_routine']) && $workout->routine_id) {
            /** @var Routine|null $routine */
            $routine = Routine::with('items')->find($workout->routine_id);
            if ($routine) {
                foreach ($items as $item) {
                    if (! empty($item['routine_item_id'])) {
                        $rItem = $routine->items->firstWhere('id', $item['routine_item_id']);
                        if ($rItem) {
                            $rItem->update([
                                'sets' => array_map(fn (array $s) => [
                                    'weight' => $s['weight'] ?? 0,
                                    'reps' => $s['reps'] ?? 0,
                                    'duration' => $s['duration'] ?? '01:00',
                                    'distance' => $s['distance'] ?? 0,
                                    'completed' => false,
                                ], $item['sets'] ?? []),
                            ]);
                        }
                    }
                }
            }
        }

        return response()->json([
            'workout_id' => $workout->id,
            'status' => 'completed',
        ]);
    }
}
