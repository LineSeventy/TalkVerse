<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(): RedirectResponse
    {
        if (! config('services.google.client_id') || ! config('services.google.client_secret')) {
            return redirect()->route('login')->withErrors([
                'email' => 'Google sign-in is not configured.',
            ]);
        }

        return Socialite::driver('google')->redirect();
    }

    public function callback(): RedirectResponse
    {
        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return redirect()->route('login')->withErrors([
                'email' => 'Unable to sign in with Google. Please try again.',
            ]);
        }

        $email = $googleUser->getEmail();
        if (! $email) {
            return redirect()->route('login')->withErrors([
                'email' => 'Google did not provide an email address.',
            ]);
        }

        $user = User::query()
            ->where('google_id', $googleUser->getId())
            ->orWhere('email', $email)
            ->first();

        if ($user) {
            $user->forceFill([
                'google_id' => $googleUser->getId(),
                'avatar_url' => $googleUser->getAvatar() ?? $user->avatar_url,
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();
        } else {
            $user = new User([
                'name' => $googleUser->getName() ?: Str::before($email, '@'),
                'username' => $this->generateUniqueUsername($email),
                'email' => $email,
                'password' => null,
                'google_id' => $googleUser->getId(),
                'avatar_url' => $googleUser->getAvatar(),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        Auth::login($user, remember: true);

        return redirect()->intended('/chat');
    }

    private function generateUniqueUsername(string $email): string
    {
        $base = Str::lower(Str::before($email, '@'));
        $base = preg_replace('/[^a-z0-9_]/', '_', $base) ?? 'user';
        $base = trim($base, '_');

        if (strlen($base) < 3) {
            $base = str_pad($base ?: 'user', 3, '0');
        }

        $candidate = substr($base, 0, 24);

        if (! User::query()->where('username', $candidate)->exists()) {
            return $candidate;
        }

        for ($i = 0; $i < 10; $i++) {
            $suffix = '_'.Str::lower(Str::random(4));
            $candidate = substr($base, 0, 24 - strlen($suffix)).$suffix;

            if (! User::query()->where('username', $candidate)->exists()) {
                return $candidate;
            }
        }

        return 'user_'.Str::lower(Str::random(8));
    }
}
