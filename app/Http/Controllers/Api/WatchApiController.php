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
                    $mt = $item->metric_type ?? 'weight_reps';
                    $rs = (int) ($item->rest_seconds ?? 90);

                    $row = [
                        'n' => $isCustom ? $ex->short_name : $resolved['short_name_ru'],
                        'mt' => $mt,
                        's' => array_map(fn (array $s) => $this->compactSet($s, $mt), $item->sets ?: [['weight' => 20, 'reps' => 10]]),
                    ];
                    if ($rs !== 90) {
                        $row['rs'] = $rs;
                    }

                    return $row;
                })->values(),
            ];
        })->values();

        return response()->json(['routines' => $compact])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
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
            $resp = ['active' => null];
            if ($forceSync) {
                $resp['sync'] = true;
            }

            return response()->json($resp)
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }
        $state = $syncService->formatState($workout);
        $resp = [
            'el' => $state['elapsed_sec'],
            'active' => [
                'id' => $workout->id,
                't' => $workout->title,
                'v' => $state['version'],
                'ex' => $this->mapItemsToWatch($state['items']),
            ],
        ];
        if ($forceSync) {
            $resp['sync'] = true;
        }

        return response()->json($resp)
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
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
            Cache::put("user:{$userId}:watch_cancel_lock", now()->timestamp + 15, 30);
            $wkId = $validated['workout_id'] ?? ($payload['workout_id'] ?? null);
            $syncService->cancelActiveForUser($userId, $wkId ? (int) $wkId : null);

            return response()->json(['st' => 'cancelled'])
                ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
        }
        $workout = ! empty($validated['workout_id'])
            ? Workout::where('user_id', $userId)->find($validated['workout_id'])
            : Workout::where('user_id', $userId)->where('status', 'in_progress')->latest('started_at')->first();
        if ($type === 'WORKOUT_START') {
            $cancelLockUntil = (int) Cache::get("user:{$userId}:watch_cancel_lock", 0);
            if (! $workout && $cancelLockUntil >= now()->timestamp) {
                return response()->json(['st' => 'cancelled']);
            }
            $startedTs = (int) ($payload['st'] ?? ($payload['started_at_ts'] ?? now()->timestamp));
            $alreadyExisted = $workout !== null;
            if (! $workout) {
                $clientStarted = Carbon::createFromTimestamp($startedTs, config('app.timezone'));
                $isInvalidTime = ($clientStarted->isFuture() && $clientStarted->diffInSeconds(now()) > 120)
                    || $clientStarted->lt(now()->subDay());
                $startedAt = $isInvalidTime ? now() : $clientStarted;
                $routineId = $payload['rid'] ?? ($payload['routine_id'] ?? null);
                $routine = ! empty($routineId)
                    ? Routine::with('items.exerciseable')->where('user_id', $userId)->find($routineId)
                    : null;
                if ($routine) {
                    $items = $this->buildItemsFromRoutine($userId, $routine, $startedTs);
                } elseif (! empty($payload['ex']) && is_array($payload['ex'])) {
                    $items = $this->hydrateWatchExercises($userId, $payload['ex']);
                } else {
                    $items = [];
                }
                $workout = Workout::create([
                    'user_id' => $userId,
                    'routine_id' => $routine?->id,
                    'title' => (string) ($payload['t'] ?? ($payload['title'] ?? ($routine?->title ?? 'Тренировка'))),
                    'status' => 'in_progress',
                    'version' => 1,
                    'started_at' => $startedAt,
                    'items' => $items,
                    'processed_ops' => [$opId],
                ]);
            }
            $state = $syncService->formatState($workout);
            $resp = [
                'id' => $workout->id,
                'st' => $workout->status,
                'v' => $state['version'],
            ];

            if ($alreadyExisted) {
                $resp['el'] = $state['elapsed_sec'];
                $resp['ex'] = $this->mapItemsToWatch($state['items']);
            }

            return response()->json($resp);
        }

        if (! $workout) {
            return response()->json(['st' => 'not_found'], 404);
        }

        if ($type === 'WORKOUT_FINISH') {
            $finishedTs = isset($payload['ft']) ? (int) $payload['ft'] : (isset($payload['finished_at_ts']) ? (int) $payload['finished_at_ts'] : null);
            $syncService->finishWorkout(
                $workout,
                ! empty($payload['update_routine']),
                is_array($payload['hr'] ?? null) ? $payload['hr'] : [],
                $finishedTs
            );

            return response()->json(['id' => $workout->id, 'st' => 'completed']);
        }

        $state = $syncService->applyCommand($workout, $opId, $type, $payload);

        return response()->json([
            'id' => $workout->id,
            'st' => $state['status'],
            'v' => $state['version'],
        ]);
    }

    public function cancel(Request $request, WorkoutSyncService $syncService): JsonResponse
    {
        $userId = $request->user()->id;
        $wkId = $request->input('workout_id') ? (int) $request->input('workout_id') : null;
        Cache::put("user:{$userId}:watch_cancel_lock", now()->timestamp + 15, 30);
        $syncService->cancelActiveForUser($userId, $wkId);

        return response()->json(['st' => 'cancelled'])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    private function buildItemsFromRoutine(int $userId, Routine $routine, int $startedTs): array
    {
        $baseIds = $routine->items
            ->where('exerciseable_type', Exercise::class)
            ->pluck('exerciseable_id');

        $overrides = UserExerciseOverride::query()
            ->where('user_id', $userId)
            ->whereIn('exercise_id', $baseIds)
            ->get()
            ->keyBy('exercise_id');

        return $routine->items->map(function ($item, int $idx) use ($overrides, $startedTs) {
            $ex = $item->exerciseable;
            $isCustom = $ex instanceof UserExercise;
            $resolved = $isCustom ? null : UserExerciseOverride::resolveFor($ex, $overrides->get($ex->id));

            return [
                'uid' => "w_{$startedTs}_{$idx}",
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
                'sets' => array_map(fn (array $s) => [
                    'weight' => (float) ($s['weight'] ?? 0),
                    'reps' => (int) ($s['reps'] ?? 0),
                    'duration' => (string) ($s['duration'] ?? '01:00'),
                    'distance' => (float) ($s['distance'] ?? 0),
                    'completed' => false,
                ], $item->sets ?: [['weight' => 20, 'reps' => 10]]),
                'expanded' => $idx === 0,
            ];
        })->values()->all();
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
        return array_map(function (array $item) {
            $mt = $item['metric_type'] ?? 'weight_reps';
            $rs = (int) ($item['rest_seconds'] ?? 90);
            $row = [
                'uid' => $item['uid'],
                'n' => $item['short_name'] ?? $item['name'],
                'mt' => $mt,
                's' => array_map(fn (array $s) => $this->compactSet($s, $mt), $item['sets'] ?? []),
            ];
            if ($rs !== 90) {
                $row['rs'] = $rs;
            }

            return $row;
        }, $items);
    }

    private function compactSet(array $s, string $mt): array
    {
        $out = [];
        if ($mt === 'weight_reps') {
            $out['w'] = (float) ($s['weight'] ?? 0);
            $out['r'] = (int) ($s['reps'] ?? 0);
        } elseif ($mt === 'reps_only') {
            $out['r'] = (int) ($s['reps'] ?? 0);
        } elseif ($mt === 'duration') {
            $out['d'] = (string) ($s['duration'] ?? '01:00');
        } else {
            $out['d'] = (string) ($s['duration'] ?? '01:00');
            $out['km'] = (float) ($s['distance'] ?? 0);
        }
        if (! empty($s['completed'])) {
            $out['c'] = true;
        }

        return $out;
    }
}
