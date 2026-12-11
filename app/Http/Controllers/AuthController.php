<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function showLogin(): Response
    {
        // Step 9: login branding from the parent/default branch
        // settings (config fallback when nothing is seeded yet).
        $settings = app(\App\Services\SettingsService::class);
        $school = $settings->schoolProp($settings->defaultBranch());

        return Inertia::render('Auth/Login', [
            'school' => [
                'name' => $school['name'],
                'logo_url' => $school['logo_url'],
                'session' => $school['session'],
            ],
            'schoolName' => $school['name'],
            'session' => $school['session'],
        ]);
    }

    public function login(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['sometimes', 'boolean'],
        ]);

        $this->ensureNotRateLimited($request);

        if (! Auth::attempt($request->only('email', 'password'), $request->boolean('remember'))) {
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'email' => 'The provided credentials do not match our records.',
            ]);
        }

        // Step 9: deactivated users cannot sign in.
        if (Auth::user()->is_active === false) {
            Auth::logout();
            RateLimiter::hit($this->throttleKey($request));

            throw ValidationException::withMessages([
                'email' => 'Your account has been deactivated. Please contact the school office.',
            ]);
        }

        Auth::user()->forceFill(['last_login_at' => now()])->save();

        RateLimiter::clear($this->throttleKey($request));

        $request->session()->regenerate();

        \App\Models\AuditLog::record('login', 'Signed in', Auth::user()->branch_id);

        return redirect()->intended(route('dashboard.index'));
    }

    public function logout(Request $request): RedirectResponse
    {
        \App\Models\AuditLog::record('logout', 'Signed out', Auth::user()?->branch_id);

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    protected function throttleKey(Request $request): string
    {
        return Str::transliterate(Str::lower($request->input('email')).'|'.$request->ip());
    }

    protected function ensureNotRateLimited(Request $request): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey($request), 5)) {
            return;
        }

        $seconds = RateLimiter::availableIn($this->throttleKey($request));

        throw ValidationException::withMessages([
            'email' => "Too many login attempts. Please try again in {$seconds} seconds.",
        ]);
    }
}
