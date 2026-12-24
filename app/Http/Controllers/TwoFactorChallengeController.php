<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelLoginLog;
use App\Services\PanelPorts;
use App\Services\RecoveryCodes;
use App\Services\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('two_factor_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor');
    }

    public function store(Request $request, PanelLoginLog $log): RedirectResponse
    {
        $id = $request->session()->get('two_factor_id');

        if (! $id) {
            return redirect()->route('login');
        }

        $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $user = User::find($id);

        // The account can be suspended between the password and the code.
        if ($user !== null && $user->isSuspended()) {
            $request->session()->forget(['two_factor_id', 'two_factor_remember', 'two_factor_attempts']);
            $log->failed($request->ip());

            return redirect()->route('login')
                ->withErrors(['email' => 'This account is suspended.']);
        }

        $code = (string) $request->input('code');
        $ok = $user !== null && $user->hasTwoFactor()
            && (Totp::verify((string) $user->two_factor_secret, $code) || RecoveryCodes::consume($user, $code));

        if (! $ok) {
            $log->failed($request->ip());

            // A wrong code five times ends this login, so a guessed code
            // cannot be tried again and again.
            $attempts = (int) $request->session()->get('two_factor_attempts', 0) + 1;

            if ($attempts >= 5) {
                $request->session()->forget(['two_factor_id', 'two_factor_remember', 'two_factor_attempts']);

                return redirect()->route('login')
                    ->withErrors(['email' => 'Too many wrong codes. Sign in again.']);
            }

            $request->session()->put('two_factor_attempts', $attempts);

            return back()->withErrors(['code' => 'The code is not correct. Use the current app code or a recovery code. You have '
                .(5 - $attempts).' tries left.']);
        }

        if (config('panel.enforce_ports') && PanelPorts::isAdminPort($request) && ! $user->isAdmin()) {
            $request->session()->invalidate();
            $log->failed($request->ip());

            return redirect()->route('login')
                ->withErrors(['email' => 'This is the admin login. Sign in on the user panel on port '.config('panel.port').' to open a hosting account.']);
        }

        $remember = (bool) $request->session()->pull('two_factor_remember', false);

        Auth::login($user, $remember);
        $request->session()->forget(['two_factor_id', 'two_factor_attempts']);
        $request->session()->regenerate();
        $request->session()->put('panel_last_seen', now()->timestamp);

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ])->save();

        Audit::log('auth.login', 'Signed in with a two factor code');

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
}
