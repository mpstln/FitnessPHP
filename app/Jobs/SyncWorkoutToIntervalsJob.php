<?php

namespace App\Jobs;

use App\Models\Workout;
use App\Services\IntervalsIcuService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SyncWorkoutToIntervalsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /**
     * Интервалы повторных попыток при сетевых ошибках (30 сек, 2 мин, 10 мин).
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [30, 120, 600];
    }

    public function __construct(public int $workoutId) {}

    public function handle(IntervalsIcuService $service): void
    {
        $workout = Workout::with('user')->find($this->workoutId);

        if (! $workout || $workout->status !== 'completed') {
            return;
        }

        if (empty($workout->user?->intervals_athlete_id) || empty($workout->user?->intervals_api_key)) {
            return;
        }

        $service->uploadWorkout($workout);
    }
}
