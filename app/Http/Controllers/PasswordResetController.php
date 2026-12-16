<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Self-service password reset with the standard Laravel mail link. When the
 * mail driver is log, the link appears in storage/logs/laravel.log.
 */
class PasswordResetController extends Controller
{
    public function request(): View
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $request->validate(['email' => ['required', 'string', 'email']]);

        if (User::where('email', $request->input('email'))->whereNotNull('system_username')->exists()) {
            return back()->withInput()->withErrors([
                'email' => 'This login uses the server password. Change it on the server, not here.',
            ]);
        }

        $status = Password::sendResetLink($request->only('email'));

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', 'The reset link is sent. Check the mailbox of the account.')
            : back()->withInput()->withErrors(['email' => 'No account uses this address.']);
    }

    public function reset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);

        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => [...Passwords::rules(), 'confirmed'],
        ]);

        if (User::where('email', $data['email'])->whereNotNull('system_username')->exists()) {
            return back()->withInput()->withErrors([
                'email' => 'This login uses the server password. Change it on the server, not here.',
            ]);
        }

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password' => $password,
                'must_change_password' => false,
                'password_changed_at' => now(),
                'remember_token' => Str::random(60),
            ])->save();
            Audit::log('auth.password_reset', 'Reset the password of '.$user->email);
        });

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput()->withErrors(['email' => 'The reset link is not valid or it is old.']);
        }

        return redirect()->route('login')->with('status', 'The password is changed. Log in with the new password.');
    }
}
