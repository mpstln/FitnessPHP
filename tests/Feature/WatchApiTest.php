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

    public function test_watch_commands_lifecycle_idempotency_and_cancellation(): void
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
        $this->withToken($token)
            ->getJson('/api/watch/routines')
            ->assertOk()
            ->assertJsonPath('routines.0.t', 'Верх тела')
            ->assertJsonPath('routines.0.ex.0.n', 'Мой жим 30°')
            ->assertJsonPath('routines.0.ex.0.rs', 120);

        $startedAtTs = now()->subMinutes(35)->timestamp;

        // 1. Старт тренировки компактным пакетом (rid + st)
        $startRes = $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_start_1',
            'type' => 'WORKOUT_START',
            'payload' => [
                'rid' => $routine->id,
                'st' => $startedAtTs,
            ],
        ])->assertOk()
            ->assertJsonPath('st', 'in_progress')
            ->assertJsonPath('v', 1);

        $workoutId = $startRes->json('id');
        $exUid = "w_{$startedAtTs}_0";

        // Проверка компактного ответа /api/watch/active
        $this->withToken($token)
            ->getJson('/api/watch/active')
            ->assertOk()
            ->assertJsonPath('active.id', $workoutId)
            ->assertJsonPath('active.t', 'Верх тела')
            ->assertJsonPath('active.v', 1)
            ->assertJsonPath('active.ex.0.uid', $exUid);

        // 2. Обновление веса (SET_UPDATE) и отметка подхода (SET_TOGGLE)
        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_update_1',
            'workout_id' => $workoutId,
            'type' => 'SET_UPDATE',
            'payload' => [
                'ex_uid' => $exUid,
                'set_idx' => 0,
                'field' => 'w',
                'value' => 65,
                'mode' => 'one',
            ],
        ])->assertOk()->assertJsonPath('v', 2);

        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_toggle_1',
            'workout_id' => $workoutId,
            'type' => 'SET_TOGGLE',
            'payload' => [
                'ex_uid' => $exUid,
                'set_idx' => 0,
                'completed' => true,
            ],
        ])->assertOk()->assertJsonPath('v', 3);

        // Повторная отправка того же op_id игнорируется (v остаётся 3)
        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_toggle_1',
            'workout_id' => $workoutId,
            'type' => 'SET_TOGGLE',
            'payload' => [
                'ex_uid' => $exUid,
                'set_idx' => 0,
                'completed' => false,
            ],
        ])->assertOk()->assertJsonPath('v', 3);

        // 3. Заглушка приёма пульса HR_APPEND
        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_hr_1',
            'workout_id' => $workoutId,
            'type' => 'HR_APPEND',
            'payload' => [
                'hr' => [115, 130, 145],
            ],
        ])->assertOk()->assertJsonPath('v', 4);

        // 4. Завершение тренировки
        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_finish_1',
            'workout_id' => $workoutId,
            'type' => 'WORKOUT_FINISH',
            'payload' => [
                'update_routine' => true,
            ],
        ])->assertOk()->assertJson(['st' => 'completed']);

        $this->assertDatabaseHas('workouts', [
            'id' => $workoutId,
            'user_id' => $user->id,
            'status' => 'completed',
            'total_volume' => 650.00,
            'avg_heart_rate' => 130,
            'max_heart_rate' => 145,
        ]);

        $this->assertEquals(65, $routineItem->fresh()->sets[0]['weight']);

        // 5. Проверка быстрой отмены тренировки без workout_id
        $this->withToken($token)->postJson('/api/watch/workouts/command', [
            'op_id' => 'op_start_2',
            'type' => 'WORKOUT_START',
            'payload' => [
                't' => 'Тренировка для отмены',
                'st' => now()->timestamp,
            ],
        ])->assertOk();

        $this->withToken($token)->postJson('/api/watch/workouts/cancel', [])
            ->assertOk()
            ->assertJson(['st' => 'cancelled']);

        $this->assertDatabaseMissing('workouts', [
            'user_id' => $user->id,
            'status' => 'in_progress',
        ]);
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
