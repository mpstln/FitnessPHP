<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Workout extends Model
{
    protected $fillable = [
        'user_id',
        'routine_id',
        'title',
        'status',
        'version',
        'started_at',
        'notify_at',
        'notified_at',
        'finished_at',
        'duration_seconds',
        'total_volume',
        'avg_heart_rate',
        'max_heart_rate',
        'calories',
        'items',
        'timer_state',
        'processed_ops',
        'muscle_stats',
        'hr_samples',
        'intervals_activity_id',
    ];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'started_at' => 'datetime',
            'notify_at' => 'datetime',
            'notified_at' => 'datetime',
            'finished_at' => 'datetime',
            'total_volume' => 'decimal:2',
            'items' => 'array',
            'timer_state' => 'array',
            'processed_ops' => 'array',
            'muscle_stats' => 'array',
            'hr_samples' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class);
    }
}
