<?php

namespace App\Services;

use App\Jobs\SyncWorkoutToIntervalsJob;
use App\Models\Routine;
use App\Models\UserStat;
use App\Models\Workout;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class WorkoutSyncService
{
    public function applyCommand(Workout $workout, string $opId, string $type, array $payload = []): array
    {
        return DB::transaction(function () use ($workout, $opId, $type, $payload) {
            /** @var Workout $locked */
            $locked = Workout::whereKey($workout->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== 'in_progress') {
                return $this->formatState($locked);
            }

            $processed = is_array($locked->processed_ops) ? $locked->processed_ops : [];
            if ($opId !== '' && in_array($opId, $processed, true)) {
                return $this->formatState($locked);
            }

            $items = is_array($locked->items) ? $locked->items : [];
            $timer = $this->normalizeTimer($locked->timer_state);
            $nowTs = now()->timestamp;

            switch ($type) {
                case 'SET_TOGGLE':
                    $exUid = (string) ($payload['ex_uid'] ?? '');
                    $setIdx = (int) ($payload['set_idx'] ?? -1);
                    $completed = (bool) ($payload['completed'] ?? false);
                    $restSec = (int) ($payload['rest_seconds'] ?? 0);

                    foreach ($items as &$item) {
                        if (($item['uid'] ?? '') === $exUid && isset($item['sets'][$setIdx])) {
                            $item['sets'][$setIdx]['completed'] = $completed;
                            if ($restSec <= 0) {
                                $restSec = (int) ($item['rest_seconds'] ?? 0);
                            }
                            break;
                        }
                    }
                    unset($item);

                    if (($timer['ex_uid'] ?? '') === $exUid) {
                        $timer = $this->defaultTimer();
                    }

                    if ($completed && $restSec > 0) {
                        $timer['rest_ends_at'] = $nowTs + $restSec;
                    } elseif (! $completed) {
                        $timer['rest_ends_at'] = 0;
                    }
                    break;

                case 'SET_UPDATE':
                    $exUid = (string) ($payload['ex_uid'] ?? '');
                    $setIdx = (int) ($payload['set_idx'] ?? 0);
                    $rawField = (string) ($payload['field'] ?? '');
                    $field = match ($rawField) {
                        'w', 'weight' => 'weight',
                        'r', 'reps' => 'reps',
                        'd', 'duration' => 'duration',
                        'km', 'distance' => 'distance',
                        default => '',
                    };
                    $mode = (string) ($payload['mode'] ?? 'one');
                    $value = $payload['value'] ?? null;

                    if ($field !== '' && $value !== null) {
                        $castVal = match ($field) {
                            'weight', 'distance' => (float) $value,
                            'reps' => (int) $value,
                            'duration' => (string) $value,
                        };

                        foreach ($items as &$item) {
                            if (($item['uid'] ?? '') === $exUid && ! empty($item['sets'])) {
                                $count = count($item['sets']);
                                $start = $mode === 'up' ? 0 : max(0, min($setIdx, $count - 1));
                                $end = $mode === 'down' ? ($count - 1) : max(0, min($setIdx, $count - 1));
                                for ($i = $start; $i <= $end; $i++) {
                                    $item['sets'][$i][$field] = $castVal;
                                }
                                break;
                            }
                        }
                        unset($item);

                        if ($field === 'duration' && ($timer['ex_uid'] ?? '') === $exUid) {
                            $newSec = $this->parseDurationToSeconds((string) $castVal);
                            if (($timer['ex_status'] ?? '') === 'running') {
                                $timer['ex_ends_at'] = $nowTs + $newSec;
                                $timer['ex_rem'] = $newSec;
                            } elseif (($timer['ex_status'] ?? '') === 'paused') {
                                $timer['ex_rem'] = $newSec;
                            }
                        }
                    }
                    break;

                case 'SET_ADD':
                    $exUid = (string) ($payload['ex_uid'] ?? '');
                    foreach ($items as &$item) {
                        if (($item['uid'] ?? '') === $exUid) {
                            $sets = $item['sets'] ?? [];
                            $last = ! empty($sets) ? end($sets) : [
                                'weight' => 20,
                                'reps' => 10,
                                'duration' => '01:00',
                                'distance' => 1.0,
                            ];
                            $item['sets'][] = [
                                'weight' => (float) ($last['weight'] ?? 20),
                                'reps' => (int) ($last['reps'] ?? 10),
                                'duration' => (string) ($last['duration'] ?? '01:00'),
                                'distance' => (float) ($last['distance'] ?? 0),
                                'completed' => false,
                            ];
                            break;
                        }
                    }
                    unset($item);
                    break;

                case 'SET_REMOVE':
                    $exUid = (string) ($payload['ex_uid'] ?? '');
                    $setIdx = (int) ($payload['set_idx'] ?? -1);
                    foreach ($items as &$item) {
                        if (($item['uid'] ?? '') === $exUid && isset($item['sets'][$setIdx]) && count($item['sets']) > 1) {
                            array_splice($item['sets'], $setIdx, 1);
                            break;
                        }
                    }
                    unset($item);
                    break;

                case 'ITEMS_REPLACE':
                    if (isset($payload['items']) && is_array($payload['items'])) {
                        $items = $payload['items'];
                    }
                    break;

                case 'TIMER_ACTION':
                    $action = (string) ($payload['action'] ?? '');
                    $exUid = (string) ($payload['ex_uid'] ?? '');
                    $durSec = max(1, (int) ($payload['duration_sec'] ?? 60));
                    $deltaSec = (int) ($payload['delta_sec'] ?? 0);

                    if ($action === 'ex_start') {
                        $timer['ex_uid'] = $exUid;
                        $timer['ex_status'] = 'running';
                        $timer['ex_ends_at'] = $nowTs + $durSec;
                        $timer['ex_rem'] = $durSec;
                        $timer['rest_ends_at'] = 0;
                    } elseif ($action === 'ex_pause') {
                        $rem = ($timer['ex_status'] ?? '') === 'running'
                            ? max(1, (int) ($timer['ex_ends_at'] ?? 0) - $nowTs)
                            : max(1, (int) ($timer['ex_rem'] ?? $durSec));
                        $timer['ex_uid'] = $exUid ?: ($timer['ex_uid'] ?? '');
                        $timer['ex_status'] = 'paused';
                        $timer['ex_ends_at'] = 0;
                        $timer['ex_rem'] = $rem;
                    } elseif ($action === 'ex_reset') {
                        $timer['ex_uid'] = '';
                        $timer['ex_status'] = 'idle';
                        $timer['ex_ends_at'] = 0;
                        $timer['ex_rem'] = 0;
                    } elseif ($action === 'rest_start') {
                        $timer['rest_ends_at'] = $nowTs + $durSec;
                    } elseif ($action === 'rest_adjust') {
                        if ((int) ($timer['rest_ends_at'] ?? 0) > $nowTs) {
                            $timer['rest_ends_at'] = max($nowTs + 5, (int) $timer['rest_ends_at'] + $deltaSec);
                        }
                    } elseif ($action === 'rest_skip') {
                        $timer['rest_ends_at'] = 0;
                    }
                    break;

                case 'HR_APPEND':
                    $incomingHr = $payload['hr'] ?? [];
                    if (is_array($incomingHr) && ! empty($incomingHr)) {
                        $clean = array_values(array_filter(array_map('intval', $incomingHr), fn (int $v) => $v > 30 && $v < 240));
                        if (! empty($clean)) {
                            $locked->hr_samples = array_slice($clean, -720);
                            $locked->avg_heart_rate = (int) round(array_sum($locked->hr_samples) / count($locked->hr_samples));
                            $locked->max_heart_rate = max($locked->hr_samples);
                        }
                    }
                    break;
            }

            if ($opId !== '') {
                $processed[] = $opId;
                if (count($processed) > 50) {
                    $processed = array_slice($processed, -50);
                }
            }

            $locked->items = $items;
            $locked->timer_state = $timer;
            $locked->processed_ops = $processed;
            $locked->version = ((int) $locked->version) + 1;
            $locked->save();

            return $this->formatState($locked);
        });
    }

    public function finishWorkout(Workout $workout, bool $updateRoutine = false, array $hrSamples = []): Workout
    {
        if ($workout->status === 'completed') {
            return $workout;
        }
        if (! empty($hrSamples)) {
            $clean = array_values(array_filter(array_map('intval', $hrSamples), fn (int $v) => $v > 30 && $v < 240));
            if (! empty($clean)) {
                $workout->hr_samples = array_slice($clean, -720);
                $workout->avg_heart_rate = (int) round(array_sum($workout->hr_samples) / count($workout->hr_samples));
                $workout->max_heart_rate = max($workout->hr_samples);
            }
        }
        $items = is_array($workout->items) ? $workout->items : [];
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
        $workout->status = 'completed';
        $workout->finished_at = $finishedAt;
        $workout->duration_seconds = max(1, (int) $workout->started_at->diffInSeconds($finishedAt));
        $workout->total_volume = $totalVolume;
        $workout->muscle_stats = $muscleStats;
        $workout->timer_state = $this->defaultTimer();
        $workout->version = ((int) $workout->version) + 1;
        $workout->save();
        UserStat::recordWorkout($workout, 1);
        if ($workout->user?->intervals_athlete_id && $workout->user?->intervals_api_key) {
            try {
                app(IntervalsIcuService::class)->uploadWorkout($workout);
            } catch (\Throwable) {
                SyncWorkoutToIntervalsJob::dispatch($workout->id);
            }
        }
        Cache::store('file')->forget("user:{$workout->user_id}:active_workout_meta");
        if ($updateRoutine && $workout->routine_id) {
            /** @var Routine|null $routine */
            $routine = Routine::with('items')
                ->where('user_id', $workout->user_id)
                ->find($workout->routine_id);
            if ($routine) {
                foreach ($items as $item) {
                    if (! empty($item['routine_item_id'])) {
                        $rItem = $routine->items->firstWhere('id', $item['routine_item_id']);
                        if ($rItem) {
                            $rItem->update([
                                'metric_type' => $item['metric_type'] ?? $rItem->metric_type,
                                'feeling' => $item['feeling'] ?? $rItem->feeling,
                                'rest_seconds' => $item['rest_seconds'] ?? $rItem->rest_seconds,
                                'notes' => $item['notes'] ?? $rItem->notes,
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

        return $workout;
    }

    public function cancelActiveForUser(int $userId, ?int $workoutId = null): void
    {
        $query = Workout::where('user_id', $userId)->where('status', 'in_progress');
        if ($workoutId) {
            $byId = (clone $query)->find($workoutId);
            if ($byId) {
                $byId->delete();
            }
        }
        $query->delete();
        Cache::store('file')->forget("user:{$userId}:active_workout_meta");
    }

    public function formatState(Workout $workout): array
    {
        $nowTs = now()->timestamp;
        $timer = $this->normalizeTimer($workout->timer_state);

        $exRem = 0;
        if (($timer['ex_status'] ?? '') === 'running') {
            $exRem = max(0, (int) ($timer['ex_ends_at'] ?? 0) - $nowTs);
            if ($exRem === 0) {
                $timer['ex_status'] = 'idle';
                $timer['ex_ends_at'] = 0;
            }
        } elseif (($timer['ex_status'] ?? '') === 'paused') {
            $exRem = max(0, (int) ($timer['ex_rem'] ?? 0));
        }
        $timer['ex_rem'] = $exRem;

        $restRem = max(0, (int) ($timer['rest_ends_at'] ?? 0) - $nowTs);
        if ($restRem === 0) {
            $timer['rest_ends_at'] = 0;
        }
        $timer['rest_rem'] = $restRem;

        return [
            'workout_id' => $workout->id,
            'status' => $workout->status,
            'version' => (int) $workout->version,
            'started_at_ts' => $workout->started_at->timestamp,
            'elapsed_sec' => max(0, $nowTs - $workout->started_at->timestamp),
            'server_ts' => $nowTs,
            'timer_state' => $timer,
            'items' => $workout->items ?? [],
        ];
    }

    public function defaultTimer(): array
    {
        return [
            'ex_uid' => '',
            'ex_status' => 'idle',
            'ex_ends_at' => 0,
            'ex_rem' => 0,
            'rest_ends_at' => 0,
        ];
    }

    private function normalizeTimer(?array $raw): array
    {
        $base = $this->defaultTimer();
        if (! is_array($raw)) {
            return $base;
        }

        return [
            'ex_uid' => (string) ($raw['ex_uid'] ?? ''),
            'ex_status' => (string) ($raw['ex_status'] ?? 'idle'),
            'ex_ends_at' => (int) ($raw['ex_ends_at'] ?? 0),
            'ex_rem' => (int) ($raw['ex_rem'] ?? 0),
            'rest_ends_at' => (int) ($raw['rest_ends_at'] ?? 0),
        ];
    }

    private function parseDurationToSeconds(string $str): int
    {
        $parts = explode(':', trim($str));
        if (count($parts) === 2) {
            return max(1, ((int) $parts[0]) * 60 + ((int) $parts[1]));
        }

        return max(1, (int) $str ?: 60);
    }
}
