<?php

namespace App\Models;

use App\Services\GasMailService;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;

#[Fillable(['name', 'email', 'password', 'gender', 'avatar', 'intervals_athlete_id', 'intervals_api_key'])]
#[Hidden(['password', 'remember_token', 'intervals_api_key'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'intervals_api_key' => 'encrypted',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $verifyUrl = URL::temporarySignedRoute(
            'verification.verify',
            Carbon::now()->addMinutes(Config::get('auth.verification.expire', 60)),
            [
                'id' => $this->getKey(),
                'hash' => sha1($this->getEmailForVerification()),
            ]
        );

        $html = "<p>Привет, <strong>{$this->name}</strong>!</p>"
            .'<p>Подтвердите ваш адрес электронной почты, перейдя по ссылке ниже:</p>'
            ."<p><a href=\"{$verifyUrl}\">Подтвердить Email</a></p>"
            .'<p>Ссылка действительна 60 минут. Если вы не создавали аккаунт и не меняли почту, просто проигнорируйте это письмо.</p>';

        app(GasMailService::class)->send($this->email, 'Подтверждение электронной почты', $html);
    }

    public function sendPasswordResetNotification($token): void
    {
        $resetUrl = url(route('password.reset', [
            'token' => $token,
            'email' => $this->getEmailForPasswordReset(),
        ], false));

        $html = "<p>Привет, <strong>{$this->name}</strong>!</p>"
            .'<p>Вы запросили сброс пароля. Нажмите на ссылку ниже, чтобы задать новый пароль:</p>'
            ."<p><a href=\"{$resetUrl}\">Сбросить пароль</a></p>"
            .'<p>Если вы не запрашивали сброс пароля, никаких действий не требуется.</p>';

        app(GasMailService::class)->send($this->email, 'Сброс пароля', $html);
    }

    public function routines(): HasMany
    {
        return $this->hasMany(Routine::class);
    }

    public function workouts(): HasMany
    {
        return $this->hasMany(Workout::class);
    }

    public function userExercises(): HasMany
    {
        return $this->hasMany(UserExercise::class);
    }

    public function stats(): HasMany
    {
        return $this->hasMany(UserStat::class);
    }

    public function exerciseOverrides(): HasMany
    {
        return $this->hasMany(UserExerciseOverride::class);
    }
}
