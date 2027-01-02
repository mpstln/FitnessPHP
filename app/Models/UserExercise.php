<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserExercise extends Model
{
    protected $fillable = [
        'user_id',
        'name',
        'name_en',
        'short_name',
        'equipment',
        'primary_muscle',
        'is_favorite',
        'secondary_muscles',
        'instructions_ru',
        'images',
        'gif_url',
        'video_url',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_favorite' => 'boolean',
            'secondary_muscles' => 'array',
            'instructions_ru' => 'array',
            'images' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getPreviewUrlAttribute(): ?string
    {
        if ($this->video_url && preg_match('/\.(mp4|webm)(\?.*)?$/i', $this->video_url)) {
            return $this->video_url;
        }

        return $this->gif_url ?: ($this->images[0] ?? null);
    }
}
