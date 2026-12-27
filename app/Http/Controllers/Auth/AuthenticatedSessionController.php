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

        // Staff accounts always use a second step: a 6-digit code sent by email.
        // Customers can turn the same step on in Profile.
        if ($user->isStaff() || $user->two_factor_login) {
            $intended = $request->session()->pull('url.intended');
            $remember = $request->boolean('remember');

            Auth::logout();
            $request->session()->regenerate();

            $request->session()->put([
                'login.pending_user' => $user->id,
                'login.pending_remember' => $remember,
                'login.pending_intended' => $intended,
            ]);

            $user->sendLoginCode();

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

        return view('auth.login-code');
    }

    public function verifyCode(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'size:6'],
        ], [
            'code.size' => 'Enter the 6-digit code from the email.',
        ]);

        $userId = $request->session()->get('login.pending_user');
        $user = is_numeric($userId) ? User::find((int) $userId) : null;

        if (! $user) {
            return redirect()->route('login')->with('error', 'Your login expired. Enter your email and password again.');
        }

        if (! $user->verifyLoginCode($data['code'])) {
            return back()->withErrors(['code' => 'This code is wrong or expired. Check the email, or log in again to get a new code.']);
        }

        $intended = $request->session()->pull('login.pending_intended');
        $remember = (bool) $request->session()->pull('login.pending_remember');

        $request->session()->forget('login.pending_user');
        $user->clearLoginCode();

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
