<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Models\UserExercise;
use App\Models\UserExerciseOverride;
use App\Models\Workout;
use App\Services\WorkoutSyncService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class WatchApiController extends Controller
{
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

        $cache->forget($codeKey);
        $cache->forget("user_active_watch_code:{$entry['user_id']}");

        $user = User::findOrFail($entry['user_id']);
        $deviceName = trim((string) ($validated['device'] ?? 'HUAWEI WATCH GT 4')) ?: 'HUAWEI WATCH GT 4';

        $token = $user->createToken("watch:{$deviceName}", ['watch:sync'])->plainTextToken;

        return response()->json([
            'token' => $token,
            'user' => $user->name,
            'device' => $deviceName,
        ]);
    }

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

        return response()->json([
            'routines' => $compact,
            'server_ts' => now()->timestamp,
        ]);
    }

    public function active(Request $request, WorkoutSyncService $syncService): JsonResponse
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
                'server_ts' => now()->timestamp,
            ]);
        }

        $state = $syncService->formatState($workout);

        return response()->json([
            'sync' => $forceSync,
            'server_ts' => $state['server_ts'],
            'timer_state' => $state['timer_state'],
            'elapsed_sec' => $state['elapsed_sec'],
            'active' => [
                'id' => $workout->id,
                't' => $workout->title,
                'version' => $state['version'],
                'st' => $state['started_at_ts'],
                'ut' => $workout->updated_at->timestamp,
                'ex' => $this->mapItemsToWatch($state['items']),
            ],
        ]);
    }

    public function command(Request $request, WorkoutSyncService $syncService): JsonResponse
    {
        $validated = $request->validate([
            'op_id' => ['required', 'string', 'max:80'],
            'workout_id' => ['nullable', 'integer'],
            'type' => ['required', 'string', 'max:40'],
            'payload' => ['nullable', 'array'],
        ]);

        $userId = $request->user()->id;
        $opId = $validated['op_id'];
        $type = $validated['type'];
        $payload = $validated['payload'] ?? [];

        if ($type === 'WORKOUT_CANCEL') {
            $syncService->cancelActiveForUser($userId, $validated['workout_id'] ?? null);

            return response()->json([
                'status' => 'cancelled',
                'server_ts' => now()->timestamp,
            ]);
        }

        $workout = ! empty($validated['workout_id'])
            ? Workout::where('user_id', $userId)->find($validated['workout_id'])
            : Workout::where('user_id', $userId)->where('status', 'in_progress')->latest('started_at')->first();

        if ($type === 'WORKOUT_START') {
            if (! $workout) {
                $startedTs = (int) ($payload['started_at_ts'] ?? now()->timestamp);
                $clientStarted = Carbon::createFromTimestamp($startedTs, config('app.timezone'));
                $startedAt = abs(now()->diffInSeconds($clientStarted, false)) > 120 ? now() : $clientStarted;

                $validRoutineId = ! empty($payload['routine_id'])
                    ? Routine::where('user_id', $userId)->whereKey($payload['routine_id'])->value('id')
                    : null;

                $items = $this->hydrateWatchExercises($userId, $payload['ex'] ?? []);

                $workout = Workout::create([
                    'user_id' => $userId,
                    'routine_id' => $validRoutineId,
                    'title' => (string) ($payload['title'] ?? 'Тренировка'),
                    'status' => 'in_progress',
                    'version' => 1,
                    'started_at' => $startedAt,
                    'items' => $items,
                    'timer_state' => $syncService->defaultTimer(),
                    'processed_ops' => [$opId],
                ]);
            }

            Cache::store('file')->put("user:{$userId}:active_workout_meta", [
                'id' => $workout->id,
                'started_at_ts' => $workout->started_at->timestamp,
            ], 3600);

            $state = $syncService->formatState($workout);

            return response()->json([
                'workout_id' => $workout->id,
                'status' => $workout->status,
                'version' => $state['version'],
                'st' => $state['started_at_ts'],
                'server_ts' => $state['server_ts'],
                'timer_state' => $state['timer_state'],
                'ex' => $this->mapItemsToWatch($state['items']),
            ]);
        }

        if (! $workout) {
            return response()->json([
                'status' => 'not_found',
                'server_ts' => now()->timestamp,
            ], 404);
        }

        if ($type === 'WORKOUT_FINISH') {
            $syncService->finishWorkout(
                $workout,
                ! empty($payload['update_routine']),
                is_array($payload['hr'] ?? null) ? $payload['hr'] : []
            );

            return response()->json([
                'workout_id' => $workout->id,
                'status' => 'completed',
                'server_ts' => now()->timestamp,
            ]);
        }

        $state = $syncService->applyCommand($workout, $opId, $type, $payload);

        return response()->json([
            'workout_id' => $workout->id,
            'status' => $state['status'],
            'version' => $state['version'],
            'st' => $state['started_at_ts'],
            'server_ts' => $state['server_ts'],
            'timer_state' => $state['timer_state'],
            'ex' => $this->mapItemsToWatch($state['items']),
        ]);
    }

    public function cancel(Request $request, WorkoutSyncService $syncService): JsonResponse
    {
        $validated = $request->validate([
            'workout_id' => ['nullable', 'integer'],
        ]);

        $syncService->cancelActiveForUser($request->user()->id, $validated['workout_id'] ?? null);

        return response()->json([
            'status' => 'cancelled',
            'server_ts' => now()->timestamp,
        ]);
    }

    public function sync(Request $request, WorkoutSyncService $syncService): JsonResponse
    {
        $validated = $request->validate([
            'workout_id' => ['nullable', 'integer'],
            'routine_id' => ['nullable', 'integer'],
            'title' => ['nullable', 'string', 'max:255'],
            'started_at_ts' => ['nullable', 'integer'],
            'finished' => ['boolean'],
            'cancelled' => ['boolean'],
            'update_routine' => ['boolean'],
            'ex' => ['nullable', 'array'],
            'hr' => ['nullable', 'array'],
        ]);
        $userId = $request->user()->id;
        if (! empty($validated['cancelled'])) {
            $syncService->cancelActiveForUser($userId, $validated['workout_id'] ?? null);

            return response()->json([
                'status' => 'cancelled',
                'server_ts' => now()->timestamp,
            ]);
        }
        $workout = ! empty($validated['workout_id'])
            ? Workout::where('user_id', $userId)->find($validated['workout_id'])
            : Workout::where('user_id', $userId)->where('status', 'in_progress')->latest('started_at')->first();
        if (! $workout) {
            $startedTs = (int) ($validated['started_at_ts'] ?? now()->timestamp);
            $clientStarted = Carbon::createFromTimestamp($startedTs, config('app.timezone'));
            $startedAt = abs(now()->diffInSeconds($clientStarted, false)) > 120 ? now() : $clientStarted;
            $validRoutineId = ! empty($validated['routine_id'])
                ? Routine::where('user_id', $userId)->whereKey($validated['routine_id'])->value('id')
                : null;
            $workout = new Workout([
                'user_id' => $userId,
                'routine_id' => $validRoutineId,
                'title' => $validated['title'] ?? 'Тренировка',
                'status' => 'in_progress',
                'version' => 1,
                'started_at' => $startedAt,
                'items' => [],
                'timer_state' => $syncService->defaultTimer(),
            ]);
        }
        if (! empty($validated['ex'])) {
            $workout->items = $this->hydrateWatchExercises($userId, $validated['ex'], $workout->items ?? []);
        }
        if (! empty($validated['finished'])) {
            $syncService->finishWorkout(
                $workout,
                ! empty($validated['update_routine']),
                $validated['hr'] ?? []
            );

            return response()->json([
                'workout_id' => $workout->id,
                'status' => 'completed',
                'server_ts' => now()->timestamp,
            ]);
        }
        $workout->version = ((int) $workout->version) + 1;
        $workout->save();
        Cache::store('file')->put("user:{$userId}:active_workout_meta", [
            'id' => $workout->id,
            'started_at_ts' => $workout->started_at->timestamp,
        ], 3600);
        $state = $syncService->formatState($workout);

        return response()->json([
            'workout_id' => $workout->id,
            'status' => 'in_progress',
            'version' => $state['version'],
            'st' => $state['started_at_ts'],
            'server_ts' => $state['server_ts'],
            'timer_state' => $state['timer_state'],
        ]);
    }

    private function hydrateWatchExercises(int $userId, array $incomingEx, array $existingItems = []): array
    {
        $existingByUid = collect($existingItems)->keyBy('uid');
        $baseIds = collect($incomingEx)->where('et', 'base')->pluck('eid')->filter()->unique();
        $customIds = collect($incomingEx)->where('et', 'custom')->pluck('eid')->filter()->unique();
        $baseExercises = Exercise::whereIn('id', $baseIds)->get()->keyBy('id');
        $overrides = UserExerciseOverride::where('user_id', $userId)->whereIn('exercise_id', $baseIds)->get()->keyBy('exercise_id');
        $customExercises = UserExercise::where('user_id', $userId)->whereIn('id', $customIds)->get()->keyBy('id');

        return collect($incomingEx)->map(function (array $wEx, int $idx) use ($existingByUid, $baseExercises, $overrides, $customExercises) {
            $uid = $wEx['uid'] ?? (string) Str::uuid();
            $prev = $existingByUid->get($uid, []);
            $et = $wEx['et'] ?? ($prev['exercise_type'] ?? 'base');
            $eid = (int) ($wEx['eid'] ?? ($prev['exercise_id'] ?? 0));
            $fullName = $prev['name'] ?? ($wEx['n'] ?? 'Упражнение');
            $previewUrl = $prev['preview_url'] ?? null;
            if ($previewUrl === null && $eid > 0) {
                if ($et === 'custom' && ($cEx = $customExercises->get($eid))) {
                    $fullName = $prev['name'] ?? $cEx->name;
                    $previewUrl = $cEx->preview_url;
                } elseif ($et === 'base' && ($bEx = $baseExercises->get($eid))) {
                    $resolved = UserExerciseOverride::resolveFor($bEx, $overrides->get($eid));
                    $fullName = $prev['name'] ?? $resolved['name_ru'];
                    $previewUrl = $resolved['preview_url'];
                }
            }

            return [
                'uid' => $uid,
                'routine_item_id' => $wEx['rid'] ?? ($prev['routine_item_id'] ?? null),
                'exercise_type' => $et,
                'exercise_id' => $eid,
                'name' => $fullName,
                'short_name' => $wEx['n'] ?? ($prev['short_name'] ?? $fullName),
                'preview_url' => $previewUrl,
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
    }

    private function mapItemsToWatch(array $items): array
    {
        return array_map(fn (array $item) => [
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
        ], $items);
    }
}
