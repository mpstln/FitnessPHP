<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\GasMailService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    public function update(Request $request, GasMailService $mailer): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $user = $request->user();

        $user->update([
            'password' => Hash::make($validated['password']),
        ]);

        $time = now()->format('d.m.Y в H:i');
        $mailer->send(
            $user->email,
            'Пароль аккаунта изменён',
            "<p>Привет, <strong>{$user->name}</strong>!</p><p>Пароль от вашего аккаунта был успешно изменён {$time}.</p>"
        );

        return back()->with('status', 'password-updated');
    }
}
