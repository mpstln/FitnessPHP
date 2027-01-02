<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Exercise extends Model
{
    protected $fillable = [
        'slug',
        'name_en',
        'name_ru',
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

    public static function muscleLabels(): array
    {
        return [
            'chest' => 'Грудь',
            'lats' => 'Широчайшие',
            'upper_back' => 'Верх спины',
            'lower_back' => 'Поясница',
            'traps' => 'Трапеции',
            'shoulders' => 'Плечи (дельты)',
            'biceps' => 'Бицепс',
            'triceps' => 'Трицепс',
            'forearms' => 'Предплечья',
            'abs' => 'Пресс',
            'quads' => 'Квадрицепсы',
            'hamstrings' => 'Бицепс бедра',
            'glutes' => 'Ягодицы',
            'adductors' => 'Приводящие бедра',
            'abductors' => 'Отводящие бедра',
            'calves' => 'Икры',
            'neck' => 'Шея',
            'cardio' => 'Кардио',
            'full_body' => 'Всё тело',
        ];
    }

    public static function equipmentLabels(): array
    {
        return [
            'barbell' => 'Штанга',
            'dumbbell' => 'Гантели',
            'bodyweight' => 'Свой вес',
            'machine' => 'Тренажёр',
            'cable' => 'Блок / Кроссовер',
            'kettlebell' => 'Гиря',
            'bands' => 'Эспандер / Резинки',
            'stability_ball' => 'Фитбол',
            'medicine_ball' => 'Медбол',
            'foam_roll' => 'Массажный ролл',
            'other' => 'Другое',
        ];
    }

    public function getPreviewUrlAttribute(): ?string
    {
        if ($this->video_url && preg_match('/\.(mp4|webm)(\?.*)?$/i', $this->video_url)) {
            return $this->video_url;
        }

        return $this->gif_url ?: ($this->images[0] ?? null);
    }

    public function getPrimaryMuscleLabelAttribute(): string
    {
        return self::muscleLabels()[$this->primary_muscle] ?? $this->primary_muscle;
    }

    public function getEquipmentLabelAttribute(): string
    {
        return self::equipmentLabels()[$this->equipment] ?? $this->equipment;
    }
}
