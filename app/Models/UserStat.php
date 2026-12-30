<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserStat extends Model
{
    protected $fillable = [
        'user_id',
        'period',
        'workouts_count',
        'total_duration_seconds',
        'total_sets',
        'total_volume',
        'muscle_stats',
    ];

    protected function casts(): array
    {
        return [
            'total_volume' => 'decimal:2',
            'muscle_stats' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Обновляет статистику за месяц, год и всё время при завершении ($sign = 1) или удалении ($sign = -1) тренировки.
     */
    public static function recordWorkout(Workout $workout, int $sign = 1): void
    {
        $periods = [
            'all_time',
            $workout->started_at->format('Y'),
            $workout->started_at->format('Y-m'),
        ];

        $completedSetsCount = 0;
        foreach ($workout->items ?? [] as $item) {
            foreach ($item['sets'] ?? [] as $set) {
                if (! empty($set['completed'])) {
                    $completedSetsCount++;
                }
            }
        }

        foreach ($periods as $period) {
            $stat = self::firstOrNew([
                'user_id' => $workout->user_id,
                'period' => $period,
            ]);

            $stat->workouts_count = max(0, (int) $stat->workouts_count + $sign);
            $stat->total_duration_seconds = max(0, (int) $stat->total_duration_seconds + ($sign * (int) $workout->duration_seconds));
            $stat->total_sets = max(0, (int) $stat->total_sets + ($sign * $completedSetsCount));
            $stat->total_volume = max(0, round((float) $stat->total_volume + ($sign * (float) $workout->total_volume), 2));

            $muscles = $stat->muscle_stats ?? [];
            foreach ($workout->muscle_stats ?? [] as $muscle => $sets) {
                $updated = round(($muscles[$muscle] ?? 0) + ($sign * $sets), 1);
                if ($updated > 0) {
                    $muscles[$muscle] = $updated;
                } else {
                    unset($muscles[$muscle]);
                }
            }
            arsort($muscles);
            $stat->muscle_stats = $muscles;

            $stat->save();
        }
    }
}
