<?php

namespace App\Http\Controllers;

use App\Services\Audit;
use App\Services\SystemAuth;
use App\Services\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $secret = $user->two_factor_confirmed_at === null ? $user->two_factor_secret : null;

        return view($request->routeIs('admin.security.*') ? 'admin.security.index' : 'security.index', [
            'user' => $user,
            'pendingSecret' => $secret,
            'pendingUri' => $secret
                ? Totp::provisioningUri($secret, (string) $user->email, (string) config('app.name'))
                : null,
        ]);
    }

    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactor()) {
            return back()->with('error', 'Two factor login is already on.');
        }

        $user->forceFill([
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route($this->indexRoute($request))
            ->with('status', 'Scan the secret in your app, then enter the code to turn on two factor login.');
    }

    public function confirm(Request $request): RedirectResponse
    {
        $request->validate([
            'code' => ['required', 'string', 'max:10'],
        ]);

        $user = $request->user();

        if (! $user->two_factor_secret) {
            return back()->with('error', 'Start the setup first.');
        }

        if (! Totp::verify($user->two_factor_secret, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'The code is not correct. Check the time on your phone and try again.']);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();

        Audit::log('security.two_factor', 'Enabled two factor login');

        return redirect()->route($this->indexRoute($request))->with('status', 'Two factor login is on.');
    }

    public function disable(Request $request, SystemAuth $systemAuth): RedirectResponse
    {
        $user = $request->user();

        if ($user->isSystemUser()) {
            $request->validate(['password' => ['required', 'string']]);

            if ($systemAuth->verify((string) $user->system_username, (string) $request->input('password')) === null) {
                throw ValidationException::withMessages([
                    'password' => 'The server password is not correct.',
                ]);
            }
        } else {
            $request->validate([
                'password' => ['required', 'current_password'],
            ]);
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        Audit::log('security.two_factor', 'Disabled two factor login');

        return redirect()->route($this->indexRoute($request))->with('status', 'Two factor login is off.');
    }

    private function indexRoute(Request $request): string
    {
        return $request->routeIs('admin.security.*') ? 'admin.security.index' : 'security.index';
    }
}
