<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class UserExerciseOverride extends Model
{
    protected $fillable = [
        'user_id',
        'exercise_id',
        'name_ru',
        'name_en',
        'short_name_ru',
        'equipment',
        'primary_muscle',
        'secondary_muscles',
        'instructions_ru',
        'images',
        'gif_url',
        'video_url',
    ];

    protected function casts(): array
    {
        return [
            'secondary_muscles' => 'array',
            'instructions_ru' => 'array',
            'images' => 'array',
        ];
    }

    public static function resolveFor(Exercise $ex, ?self $ov): array
    {
        $gif = $ov && $ov->gif_url !== null ? $ov->gif_url : $ex->gif_url;
        $imgs = $ov && $ov->images !== null ? $ov->images : ($ex->images ?? []);

        return [
            'name_ru' => $ov?->name_ru ?: $ex->name_ru,
            'short_name_ru' => $ov?->short_name_ru ?: $ex->short_name_ru,
            'primary_muscle' => $ov?->primary_muscle ?: $ex->primary_muscle,
            'secondary_muscles' => $ov && $ov->secondary_muscles !== null
                ? $ov->secondary_muscles
                : ($ex->secondary_muscles ?? []),
            'preview_url' => $gif ?: ($imgs[0] ?? null),
        ];
    }
}
