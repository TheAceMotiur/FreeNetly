<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelLoginLog;
use App\Services\PanelPorts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, PanelLoginLog $log): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            $log->failed($request->ip());

            throw ValidationException::withMessages([
                'email' => 'The email or password is not correct.',
            ]);
        }

        /** @var User $user */
        $user = Auth::user();

        if ($user->isSuspended()) {
            Auth::logout();
            $request->session()->invalidate();
            $log->failed($request->ip());

            throw ValidationException::withMessages([
                'email' => 'This account is suspended.',
            ]);
        }

        if ($user->hasTwoFactor()) {
            $remember = $request->boolean('remember');

            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerate();
            $request->session()->put('two_factor_id', $user->id);
            $request->session()->put('two_factor_remember', $remember);
            $request->session()->put('two_factor_attempts', 0);

            return redirect()->route('two-factor.show');
        }

        $request->session()->regenerate();
        $request->session()->put('panel_last_seen', now()->timestamp);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        Audit::log('auth.login', 'Signed in from '.$request->ip());

        if ($user->must_change_password) {
            return redirect()->route('password.change');
        }

        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request)) {
            return $user->isAdmin()
                ? redirect()->intended(PanelPorts::adminUrl($request, '/admin'))
                : redirect()->away(PanelPorts::userUrl($request, '/'));
        }

        return redirect()->intended(route('dashboard'));
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
