<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redirect;
use Illuminate\View\View;

class ProfileController extends Controller
{
    /**
     * Display the user's profile form.
     */
    public function edit(Request $request): View
    {
        $user = $request->user();

        $devices = $user->tokens()
            ->where('name', 'like', 'watch:%')
            ->latest()
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'name' => str_replace('watch:', '', $t->name),
                'connected_at' => $t->created_at?->format('d.m.Y H:i') ?? '',
                'last_used' => $t->last_used_at?->diffForHumans() ?? 'ещё не синхронизировались',
            ]);

        $watchCode = $this->getOrCreateWatchCode($user->id);

        return view('profile.edit', [
            'user' => $user,
            'watchDevices' => $devices,
            'watchCode' => $watchCode['code'],
            'watchExpiresAt' => $watchCode['expires_at'],
        ]);
    }

    public function refreshWatchCode(Request $request): RedirectResponse
    {
        $this->getOrCreateWatchCode($request->user()->id, true);

        return Redirect::route('profile.edit')->with('status', 'Код подключения часов обновлён');
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $validated = $request->validated();

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'gender' => $validated['gender'],
        ]);

        $emailChanged = $user->isDirty('email');
        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        if ($request->boolean('remove_avatar')) {
            $user->avatar = null;
        } elseif ($request->hasFile('avatar')) {
            $encoded = $this->encodeAvatar($request->file('avatar')->getPathname());
            if ($encoded !== null) {
                $user->avatar = $encoded;
            }
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return Redirect::route('profile.edit')->with('status', 'profile-updated');
    }

    private function encodeAvatar(string $path): ?string
    {
        $raw = @file_get_contents($path);
        if ($raw === false) {
            return null;
        }

        $src = @imagecreatefromstring($raw);
        if (! $src) {
            return null;
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $side = min($w, $h);
        $srcX = (int) floor(($w - $side) / 2);
        $srcY = (int) floor(($h - $side) / 2);

        $dst = imagecreatetruecolor(128, 128);
        imagealphablending($dst, false);
        imagesavealpha($dst, true);
        imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, 128, 128, $side, $side);

        ob_start();
        imagepng($dst, null, 7);
        $pngData = ob_get_clean();

        imagedestroy($src);
        imagedestroy($dst);

        return $pngData ? 'data:image/png;base64,'.base64_encode($pngData) : null;
    }

    public function revokeWatchToken(Request $request, int $tokenId): RedirectResponse
    {
        $request->user()->tokens()
            ->where('name', 'like', 'watch:%')
            ->where('id', $tokenId)
            ->delete();

        return Redirect::route('profile.edit')->with('status', 'watch-disconnected');
    }

    public function forceSyncWatch(Request $request, int $tokenId): RedirectResponse
    {
        $token = $request->user()->tokens()
            ->where('name', 'like', 'watch:%')
            ->findOrFail($tokenId);

        Cache::store('file')->put(
            "watch_force_sync:{$token->id}",
            true,
            now()->addMinutes(15)
        );

        return Redirect::route('profile.edit')->with('status', 'watch-sync-queued');
    }

    private function getOrCreateWatchCode(int $userId, bool $forceNew = false): array
    {
        $cache = Cache::store('file');
        $userKey = "user_active_watch_code:{$userId}";
        $existing = $cache->get($userKey);

        if (! $forceNew && $existing && ($existing['expires_at'] ?? 0) > now()->timestamp + 5) {
            return $existing;
        }

        if (! empty($existing['code'])) {
            $cache->forget("watch_pair_code:{$existing['code']}");
        }

        do {
            $code = (string) random_int(100000, 999999);
        } while ($cache->has("watch_pair_code:{$code}"));

        $expiresAt = now()->addMinutes(5);

        $cache->put("watch_pair_code:{$code}", [
            'user_id' => $userId,
            'attempts' => 0,
        ], $expiresAt);

        $payload = [
            'code' => $code,
            'expires_at' => $expiresAt->timestamp,
        ];

        $cache->put($userKey, $payload, $expiresAt);

        return $payload;
    }

    /**
     * Delete the user's account.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    public function updateIntervals(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'intervals_athlete_id' => ['nullable', 'string', 'max:50'],
            'intervals_api_key' => ['nullable', 'string', 'max:255'],
            'disconnect_intervals' => ['nullable', 'boolean'],
        ]);

        $user = $request->user();

        if ($request->boolean('disconnect_intervals')) {
            $user->update([
                'intervals_athlete_id' => null,
                'intervals_api_key' => null,
            ]);

            return Redirect::route('profile.edit')->with('status', 'intervals-disconnected');
        }

        $updates = [
            'intervals_athlete_id' => trim((string) ($validated['intervals_athlete_id'] ?? '')) ?: null,
        ];

        if (! empty($validated['intervals_api_key'])) {
            $updates['intervals_api_key'] = trim($validated['intervals_api_key']);
        }

        $user->update($updates);

        return Redirect::route('profile.edit')->with('status', 'intervals-updated');
    }
}
