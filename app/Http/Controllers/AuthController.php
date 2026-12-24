<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelLoginLog;
use App\Services\PanelPorts;
use App\Services\SystemAuth;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, PanelLoginLog $log, SystemAuth $systemAuth): RedirectResponse
    {
        $login = trim((string) $request->input('email'));
        $isEmail = str_contains($login, '@');
        $request->merge(['email' => $isEmail ? strtolower($login) : $login]);

        $credentials = $request->validate([
            'email' => ['required', 'string', 'max:190'],
            'password' => ['required', 'string'],
        ]);

        $remember = $request->boolean('remember');

        if ($isEmail) {
            if (! Auth::attempt([
                'email' => strtolower($login),
                'password' => $credentials['password'],
            ], $remember)) {
                return $this->failed($request, $log, 'The email or password is not correct.');
            }

            /** @var User $user */
            $user = Auth::user();

            if ($user->isSuspended()) {
                Auth::logout();
                $request->session()->invalidate();

                return $this->failed($request, $log, 'This account is suspended.');
            }

            return $this->completeLogin($request, $log, $user, $remember);
        }

        // A hosting account logs in with its username.
        $username = strtolower($login);

        if (User::where('username', $username)->exists()) {
            if (! Auth::attempt([
                'username' => $username,
                'password' => $credentials['password'],
            ], $remember)) {
                return $this->failed($request, $log, 'The username or password is not correct.');
            }

            /** @var User $user */
            $user = Auth::user();

            if ($user->isSuspended()) {
                Auth::logout();
                $request->session()->invalidate();

                return $this->failed($request, $log, 'This account is suspended.');
            }

            return $this->completeLogin($request, $log, $user, $remember);
        }

        $serverUser = $systemAuth->verify($login, $credentials['password']);

        if ($serverUser === null) {
            return $this->failed($request, $log, 'The server username or password is not correct.');
        }

        if (! $serverUser['admin']) {
            return $this->failed($request, $log, 'This server user cannot open the panel. Use root or a sudo user.');
        }

        $user = $this->systemUser($serverUser);

        if ($user->isSuspended()) {
            return $this->failed($request, $log, 'This account is suspended.');
        }

        return $this->completeLogin($request, $log, $user, $remember);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    /**
     * @param  array{username: string, name: string, admin: bool}  $serverUser
     */
    private function systemUser(array $serverUser): User
    {
        $user = User::firstOrNew(['system_username' => $serverUser['username']]);

        if (! $user->exists) {
            $user->forceFill([
                'email' => $this->systemEmail($serverUser['username']),
                'email_verified_at' => now(),
                'password' => Str::random(64),
            ]);
        }

        $user->forceFill([
            'name' => $serverUser['name'],
            'role' => 'admin',
            'must_change_password' => false,
        ])->save();

        return $user;
    }

    private function systemEmail(string $username): string
    {
        $local = strtolower($username);
        $email = $local.'@freenetly.local';

        if (! User::where('email', $email)->exists()) {
            return $email;
        }

        for ($number = 2; $number < 100; $number++) {
            $candidate = $local.$number.'@freenetly.local';

            if (! User::where('email', $candidate)->exists()) {
                return $candidate;
            }
        }

        return $local.'-'.Str::lower(Str::random(8)).'@freenetly.local';
    }

    private function completeLogin(Request $request, PanelLoginLog $log, User $user, bool $remember): RedirectResponse
    {
        // Each panel port has its own session. A hosting account signs in on
        // the user port, so the admin login does not send it to that port.
        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request) && ! $user->isAdmin()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            $this->failed(
                $request,
                $log,
                'This is the admin login. Sign in on the user panel on port '.config('panel.port').' to open a hosting account.'
            );
        }

        if ($user->hasTwoFactor()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerate();
            $request->session()->put('two_factor_id', $user->id);
            $request->session()->put('two_factor_remember', $remember);
            $request->session()->put('two_factor_attempts', 0);

            return redirect()->route('two-factor.show');
        }

        if (! Auth::check()) {
            Auth::login($user, $remember);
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

    private function failed(Request $request, PanelLoginLog $log, string $message): never
    {
        $log->failed($request->ip());

        throw ValidationException::withMessages([
            'email' => $message,
        ]);
    }
}
