<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.gas.url' => 'https://google.com',
            'services.gas.token' => 'test-token',
        ]);
    }

    public function test_reset_password_link_screen_can_be_rendered(): void
    {
        $response = $this->get('/forgot-password');

        $response->assertStatus(200);
    }

    public function test_reset_password_link_can_be_requested(): void
    {
        Http::fake(['*' => Http::response('OK', 200)]);

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        Http::assertSent(fn (Request $request) => $request['to'] === $user->email
            && str_contains($request['html'], '/reset-password/'));
    }

    public function test_reset_password_screen_can_be_rendered(): void
    {
        $capturedHtml = '';
        Http::fake([
            '*' => function (Request $request) use (&$capturedHtml) {
                $capturedHtml = $request['html'] ?? '';

                return Http::response('OK', 200);
            },
        ]);

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        preg_match('/\/reset-password\/([a-zA-Z0-9]+)/', $capturedHtml, $matches);
        $token = $matches[1] ?? '';

        $this->assertNotEmpty($token);

        $response = $this->get('/reset-password/'.$token);
        $response->assertStatus(200);
    }

    public function test_password_can_be_reset_with_valid_token(): void
    {
        $capturedHtml = '';
        Http::fake([
            '*' => function (Request $request) use (&$capturedHtml) {
                $capturedHtml = $request['html'] ?? '';

                return Http::response('OK', 200);
            },
        ]);

        $user = User::factory()->create();

        $this->post('/forgot-password', ['email' => $user->email]);

        preg_match('/\/reset-password\/([a-zA-Z0-9]+)/', $capturedHtml, $matches);
        $token = $matches[1] ?? '';

        $response = $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('login'));
    }
}
