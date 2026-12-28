<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class RoutineExercise extends Model
{
    protected $fillable = [
        'routine_id',
        'exerciseable_type',
        'exerciseable_id',
        'sort_order',
        'metric_type',
        'feeling',
        'target_sets',
        'target_reps',
        'rest_seconds',
        'notes',
        'sets',
    ];

    protected function casts(): array
    {
        return [
            'sets' => 'array',
        ];
    }

    public function routine(): BelongsTo
    {
        return $this->belongsTo(Routine::class);
    }

    public function exerciseable(): MorphTo
    {
        return $this->morphTo();
    }
}
