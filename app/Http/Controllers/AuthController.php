<?php

namespace App\Http\Controllers;

use App\Models\LoginEvent;
use App\Models\User;
use App\Services\SecurityGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AuthController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/Login');
    }

    public function store(Request $request, SecurityGuard $guard): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:254'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');
        $login = strtolower(trim((string) $credentials['email']));

        if (! str_contains($login, '@')) {
            $login = (string) User::query()->where('username', $login)->value('email');
        }

        $email = $login !== '' ? $login : strtolower((string) $credentials['email']);

        if (! Auth::attempt(['email' => $email, 'password' => $credentials['password']], $remember)) {
            $guard->noteFailure($request->ip());
            LoginEvent::record($request, (string) $credentials['email'], false);

            throw ValidationException::withMessages([
                'email' => 'These details do not match any account.',
            ]);
        }

        $request->session()->regenerate();
        $guard->clear($request->ip());

        $user = $request->user();

        if (! $user instanceof User || $user->isSuspended()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            LoginEvent::record($request, $email, false, $user instanceof User ? $user : null);

            throw ValidationException::withMessages([
                'email' => 'This account is suspended. Contact the administrator.',
            ]);
        }

        if ($user->hasTwoFactor()) {
            Auth::guard('web')->logout();

            $request->session()->put('two_factor_id', $user->id);
            $request->session()->put('two_factor_remember', $remember);
            $request->session()->regenerateToken();

            return to_route('two-factor.challenge');
        }

        $user->forceFill(['last_login_at' => now()])->save();
        LoginEvent::record($request, $user->email, true, $user);

        return redirect()->intended(route('dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with('success', 'You are signed out.');
    }
}
