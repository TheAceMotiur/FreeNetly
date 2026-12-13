<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\PanelLoginLog;
use App\Services\PanelPorts;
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
            'code' => ['required', 'string', 'max:10'],
        ]);

        $user = User::find($id);

        if (! $user || ! $user->hasTwoFactor() || ! Totp::verify((string) $user->two_factor_secret, (string) $request->input('code'))) {
            $log->failed($request->ip());

            return back()->withErrors(['code' => 'The code is not correct. Use the current code from your app.']);
        }

        $remember = (bool) $request->session()->pull('two_factor_remember', false);

        Auth::login($user, $remember);
        $request->session()->forget('two_factor_id');
        $request->session()->regenerate();
        $request->session()->put('panel_last_seen', now()->timestamp);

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
