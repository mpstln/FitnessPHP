<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workout;
use App\Services\IntervalsIcuService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntervalsSyncTest extends TestCase
{
    use RefreshDatabase;

    public function test_intervals_credentials_are_saved_encrypted_and_uploaded_on_finish(): void
    {
        Http::fake([
            'intervals.icu/*' => Http::response(['id' => 'i-auto-1'], 200),
        ]);

        $user = User::factory()->create();

        $this->actingAs($user)
            ->patch('/profile/intervals', [
                'intervals_athlete_id' => 'i998877',
                'intervals_api_key' => 'secret-intervals-key',
            ])
            ->assertRedirect('/profile');

        $user->refresh();
        $this->assertSame('i998877', $user->intervals_athlete_id);
        $this->assertSame('secret-intervals-key', $user->intervals_api_key);

        $workout = Workout::create([
            'user_id' => $user->id,
            'title' => 'Спина и бицепс',
            'status' => 'in_progress',
            'started_at' => now()->subMinutes(45),
            'items' => [
                [
                    'name' => 'Тяга верхнего блока',
                    'metric_type' => 'weight_reps',
                    'primary_muscle' => 'lats',
                    'sets' => [
                        ['weight' => 60, 'reps' => 12, 'completed' => true],
                    ],
                ],
            ],
        ]);

        $this->actingAs($user)
            ->postJson("/workouts/{$workout->id}/finish", [
                'items' => $workout->items,
                'update_routine' => false,
            ])
            ->assertOk();

        $this->assertSame('i-auto-1', $workout->fresh()->intervals_activity_id);
    }

    public function test_tcx_generation_and_upload_to_intervals_api(): void
    {
        Http::fake([
            'intervals.icu/*' => Http::response(['id' => 'i-act-555'], 200),
        ]);

        $user = User::factory()->create([
            'intervals_athlete_id' => 'i12345',
            'intervals_api_key' => 'my-api-key',
        ]);

        $workout = Workout::create([
            'user_id' => $user->id,
            'title' => 'Ноги',
            'status' => 'completed',
            'started_at' => now()->subHour(),
            'finished_at' => now(),
            'duration_seconds' => 3600,
            'total_volume' => 2400,
            'avg_heart_rate' => 135,
            'max_heart_rate' => 162,
            'hr_samples' => [110, 135, 162],
            'items' => [
                [
                    'name' => 'Приседания со штангой',
                    'metric_type' => 'weight_reps',
                    'sets' => [
                        ['weight' => 100, 'reps' => 8, 'completed' => true],
                    ],
                ],
            ],
        ]);

        $service = app(IntervalsIcuService::class);
        $tcx = $service->buildTcx($workout);

        $this->assertStringContainsString('<TrainingCenterDatabase', $tcx);
        $this->assertStringContainsString('<Value>162</Value>', $tcx);
        $this->assertStringContainsString('Приседания со штангой: 100 кг × 8', $tcx);

        $activityId = $service->uploadWorkout($workout);
        $this->assertSame('i-act-555', $activityId);
        $this->assertSame('i-act-555', $workout->fresh()->intervals_activity_id);
    }
}
