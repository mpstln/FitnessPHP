<?php

namespace Database\Seeders;

use App\Models\Exercise;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class ExerciseSeeder extends Seeder
{
    public function run(): void
    {
        if (Exercise::exists()) {
            return;
        }

        $path = database_path('data/exercises_merged.json');

        if (! File::exists($path)) {
            $this->command->warn("Файл {$path} не найден.");

            return;
        }

        $items = json_decode(File::get($path), true);
        $now = now();

        foreach (array_chunk($items, 250) as $chunk) {
            $rows = array_map(fn (array $item) => [
                'slug' => $item['slug'],
                'name_en' => $item['name_en'],
                'name_ru' => $item['name_ru'] ?: $item['name_en'],
                'short_name_ru' => mb_substr($item['short_name_ru'] ?: $item['name_en'], 0, 40),
                'equipment' => $item['equipment'] ?? 'other',
                'primary_muscle' => $item['primary_muscle'] ?? 'other',
                'secondary_muscles' => json_encode($item['secondary_muscles'] ?? [], JSON_UNESCAPED_UNICODE),
                'instructions_ru' => json_encode($item['instructions_ru'] ?? [], JSON_UNESCAPED_UNICODE),
                'images' => json_encode($item['images'] ?? [], JSON_UNESCAPED_UNICODE),
                'gif_url' => $item['gif_url'] ?? null,
                'video_url' => $item['video_url'] ?? null,
                'created_at' => $now,
                'updated_at' => $now,
            ], $chunk);

            Exercise::upsert(
                $rows,
                ['slug'],
                ['name_ru', 'short_name_ru', 'equipment', 'primary_muscle', 'secondary_muscles', 'instructions_ru', 'images', 'gif_url', 'video_url', 'updated_at']
            );
        }

        $this->command->info('Загружено упражнений: '.count($items));
    }
}
