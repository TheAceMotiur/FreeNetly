<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (! Auth::attempt($data, $request->boolean('remember'))) {
            throw ValidationException::withMessages([
                'email' => 'These details do not match our records.',
            ]);
        }

        $user = $request->user();

        // Staff accounts always use a second step. An authenticator app is used
        // when it is set up; otherwise a 6-digit code goes by email. Customers
        // can turn either step on in Profile.
        if ($user->isStaff() || $user->two_factor_login || $user->hasTotp()) {
            $intended = $request->session()->pull('url.intended');
            $remember = $request->boolean('remember');

            Auth::logout();
            $request->session()->regenerate();

            $request->session()->put([
                'login.pending_user' => $user->id,
                'login.pending_remember' => $remember,
                'login.pending_intended' => $intended,
            ]);

            if ($user->hasTotp()) {
                $request->session()->put('login.pending_method', 'totp');

                return redirect()->route('login.code')
                    ->with('status', 'Enter the 6-digit code from your authenticator app, or one of your backup codes.');
            }

            $request->session()->put('login.pending_method', 'email');

            try {
                $user->sendLoginCode();
            } catch (\Throwable $exception) {
                report($exception);

                return redirect()->route('login.code')
                    ->with('error', 'The login code email could not be sent. '.$exception->getMessage());
            }

            return redirect()->route('login.code')
                ->with('status', 'We sent a 6-digit login code to '.$user->email.'.');
        }

        $this->completeLogin($request, $user, $request->boolean('remember'));

        return redirect()->intended(route('dashboard', absolute: false));
    }

    public function showCode(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('login.pending_user')) {
            return redirect()->route('login');
        }

        return view('auth.login-code', [
            'method' => (string) $request->session()->get('login.pending_method', 'email'),
        ]);
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $method = (string) $request->session()->get('login.pending_method', 'email');
        $totp = $method === 'totp';

        $data = $request->validate([
            'code' => $totp ? ['required', 'string', 'max:32'] : ['required', 'string', 'size:6'],
        ], [
            'code.size' => 'Enter the 6-digit code from the email.',
            'code.max' => 'Enter the 6-digit code from your app, or one backup code.',
        ]);

        $userId = $request->session()->get('login.pending_user');
        $user = is_numeric($userId) ? User::find((int) $userId) : null;

        if (! $user) {
            return redirect()->route('login')->with('error', 'Your login expired. Enter your email and password again.');
        }

        $ok = $totp
            ? $user->verifySecondFactor($data['code'])
            : $user->verifyLoginCode($data['code']);

        if (! $ok) {
            return back()->withErrors(['code' => $totp
                ? 'This code is wrong or was used before. Check your authenticator app, or use a backup code.'
                : 'This code is wrong or expired. Check the email, or log in again to get a new code.']);
        }

        $intended = $request->session()->pull('login.pending_intended');
        $remember = (bool) $request->session()->pull('login.pending_remember');

        $request->session()->forget(['login.pending_user', 'login.pending_method']);

        if (! $totp) {
            $user->clearLoginCode();
        }

        $this->completeLogin($request, $user, $remember);

        return redirect($intended ?: route($user->isAdmin() ? 'admin.dashboard' : 'dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    private function completeLogin(Request $request, User $user, bool $remember): void
    {
        $ip = (string) $request->ip();
        $isNewPlace = $user->last_login_ip !== null && $user->last_login_ip !== $ip;

        Auth::login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill([
            'last_login_at' => now(),
            'last_login_ip' => $ip,
        ])->save();

        if ($isNewPlace) {
            Notifier::loginAlert($user, $ip, substr((string) $request->userAgent(), 0, 200));
        }
    }
}
