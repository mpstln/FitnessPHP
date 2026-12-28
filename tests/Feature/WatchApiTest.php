<?php

namespace Tests\Feature;

use App\Models\Exercise;
use App\Models\Routine;
use App\Models\User;
use App\Models\UserExerciseOverride;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WatchApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_watch_pairing_refreshes_code_and_supports_multiple_devices(): void
    {
        $user = User::factory()->create();

        // 1. Открываем профиль и получаем первый 6-значный код
        $res1 = $this->actingAs($user)->get('/profile')->assertOk();
        $code1 = $res1->viewData('watchCode');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code1);

        // Повторное открытие профиля до истечения 5 минут возвращает тот же код
        $this->actingAs($user)
            ->get('/profile')
            ->assertViewHas('watchCode', $code1);

        // Через 6 минут код автоматически перегенерируется при открытии профиля
        $this->travel(6)->minutes();
        $res2 = $this->actingAs($user)->get('/profile')->assertOk();
        $code2 = $res2->viewData('watchCode');
        $this->assertNotEquals($code1, $code2);

        // Старый код больше не действует
        $this->postJson('/api/watch/pair', ['code' => $code1])->assertStatus(422);

        // 2. Привязываем первые часы
        $pair1 = $this->postJson('/api/watch/pair', [
            'code' => $code2,
            'device' => 'HUAWEI WATCH GT 4 Black',
        ])->assertOk()->assertJsonStructure(['token', 'user', 'device']);

        $token1 = $pair1->json('token');

        // Одноразовый код сгорает сразу после привязки
        $this->postJson('/api/watch/pair', ['code' => $code2])->assertStatus(422);

        // 3. Открываем профиль: видим 1 подключённые часы и новый код для следующих
        $profileAfterFirst = $this->actingAs($user)->get('/profile')->assertOk();
        $devicesAfterFirst = $profileAfterFirst->viewData('watchDevices');
        $this->assertCount(1, $devicesAfterFirst);
        $this->assertSame('HUAWEI WATCH GT 4 Black', $devicesAfterFirst->first()['name']);
        $code3 = $profileAfterFirst->viewData('watchCode');

        // 4. Привязываем вторые часы
        $pair2 = $this->postJson('/api/watch/pair', [
            'code' => $code3,
            'device' => 'HUAWEI WATCH GT 4 Silver',
        ])->assertOk();

        $token2 = $pair2->json('token');

        // Оба устройства отображаются в профиле
        $profileAfterSecond = $this->actingAs($user)->get('/profile')->assertOk();
        $devicesAfterSecond = $profileAfterSecond->viewData('watchDevices');
        $this->assertCount(2, $devicesAfterSecond);

        $firstDeviceId = $devicesAfterSecond->firstWhere('name', 'HUAWEI WATCH GT 4 Black')['id'];

        // 5. Отвязываем только первые часы — вторые продолжают работать
        $this->actingAs($user)
            ->delete("/profile/watch-tokens/{$firstDeviceId}")
            ->assertRedirect('/profile');

        $devicesRemaining = $this->actingAs($user)
            ->get('/profile')
            ->viewData('watchDevices');
        $this->assertCount(1, $devicesRemaining);
        $this->assertSame('HUAWEI WATCH GT 4 Silver', $devicesRemaining->first()['name']);

        // Сбрасываем кэш гарда Sanctum и проверяем доступ обоих токенов
        $this->app['auth']->forgetGuards();
        $this->withToken($token1)->getJson('/api/watch/routines')->assertUnauthorized();

        $this->app['auth']->forgetGuards();
        $this->withToken($token2)->getJson('/api/watch/routines')->assertOk();
    }

    public function test_watch_can_fetch_routines_and_sync_active_and_completed_workout(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('watch:HUAWEI WATCH GT 4', ['watch:sync'])->plainTextToken;

        $exercise = Exercise::create([
            'slug' => 'incline-bench-test',
            'name_en' => 'Incline Bench Press',
            'name_ru' => 'Жим штанги на наклонной скамье',
            'short_name_ru' => 'Жим наклонный',
            'equipment' => 'barbell',
            'primary_muscle' => 'chest',
            'secondary_muscles' => ['triceps'],
        ]);

        UserExerciseOverride::create([
            'user_id' => $user->id,
            'exercise_id' => $exercise->id,
            'name_ru' => 'Мой жим под углом',
            'short_name_ru' => 'Мой жим 30°',
        ]);

        $routine = Routine::create(['user_id' => $user->id, 'title' => 'Верх тела']);
        $routineItem = $routine->items()->create([
            'exerciseable_type' => Exercise::class,
            'exerciseable_id' => $exercise->id,
            'sort_order' => 0,
            'rest_seconds' => 120,
            'sets' => [
                ['weight' => 60, 'reps' => 10, 'duration' => '01:00', 'distance' => 0, 'completed' => false],
            ],
        ]);

        // 1. Загрузка компактного списка шаблонов
        $this->withToken($token)
            ->getJson('/api/watch/routines')
            ->assertOk()
            ->assertJsonPath('routines.0.t', 'Верх тела')
            ->assertJsonPath('routines.0.ex.0.n', 'Мой жим 30°')
            ->assertJsonPath('routines.0.ex.0.rs', 120);

        $startedAtTs = now()->subMinutes(35)->timestamp;

        // 2. Промежуточная синхронизация активной тренировки с часов
        $progressRes = $this->withToken($token)->postJson('/api/watch/workouts/sync', [
            'routine_id' => $routine->id,
            'title' => 'Верх тела',
            'started_at_ts' => $startedAtTs,
            'finished' => false,
            'ex' => [
                [
                    'rid' => $routineItem->id,
                    'et' => 'base',
                    'eid' => $exercise->id,
                    'n' => 'Мой жим 30°',
                    'pm' => 'chest',
                    'sm' => ['triceps'],
                    'mt' => 'weight_reps',
                    'rs' => 120,
                    's' => [
                        ['w' => 65, 'r' => 10, 'c' => true],
                    ],
                ],
            ],
        ])->assertOk()->assertJson(['status' => 'in_progress']);

        $workoutId = $progressRes->json('workout_id');

        // Проверка эндпоинта /api/watch/active
        $this->withToken($token)
            ->getJson('/api/watch/active')
            ->assertOk()
            ->assertJsonPath('active.id', $workoutId)
            ->assertJsonPath('active.t', 'Верх тела');

        // 3. Завершение тренировки с часов с пульсом и обновлением весов в шаблоне
        $this->withToken($token)->postJson('/api/watch/workouts/sync', [
            'workout_id' => $workoutId,
            'routine_id' => $routine->id,
            'title' => 'Верх тела',
            'started_at_ts' => $startedAtTs,
            'finished' => true,
            'update_routine' => true,
            'hr' => [115, 130, 145],
            'ex' => [
                [
                    'rid' => $routineItem->id,
                    'et' => 'base',
                    'eid' => $exercise->id,
                    'n' => 'Мой жим 30°',
                    'pm' => 'chest',
                    'sm' => ['triceps'],
                    'mt' => 'weight_reps',
                    'rs' => 120,
                    's' => [
                        ['w' => 65, 'r' => 10, 'c' => true],
                    ],
                ],
            ],
        ])->assertOk()->assertJson(['status' => 'completed']);

        $this->assertDatabaseHas('workouts', [
            'id' => $workoutId,
            'user_id' => $user->id,
            'status' => 'completed',
            'total_volume' => 650.00,
            'avg_heart_rate' => 130,
            'max_heart_rate' => 145,
        ]);

        $this->assertEquals(65, $routineItem->fresh()->sets[0]['weight']);
    }

    public function test_token_without_watch_ability_is_forbidden(): void
    {
        $user = User::factory()->create();
        $limitedToken = $user->createToken('web-only', ['other:ability'])->plainTextToken;

        $this->withToken($limitedToken)
            ->getJson('/api/watch/routines')
            ->assertForbidden();
    }
}
