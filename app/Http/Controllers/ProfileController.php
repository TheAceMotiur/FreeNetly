<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        $emailChanged = strtolower($data['email']) !== strtolower((string) $user->email);

        $user->update($data);

        if ($emailChanged) {
            // A new address must be proven before order notices go there.
            $user->forceFill(['email_verified_at' => null])->save();
            $user->sendEmailVerificationNotification();

            return back()->with('status', 'Profile saved. We sent a verification link to your new email address. Verify it before your next order.');
        }

        return back()->with('status', 'Profile saved.');
    }

    /**
     * Turn the email login code on or off for a customer account.
     */
    public function updateTwoFactor(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'The current password is wrong.',
        ]);

        $user = $request->user();

        if ($user->isStaff()) {
            return back()->with('status', 'Staff accounts always use a login code.');
        }

        $user->forceFill(['two_factor_login' => ! $user->two_factor_login])->save();

        return back()->with('status', $user->two_factor_login
            ? 'Two-step login is on. We will email you a 6-digit code each time you log in.'
            : 'Two-step login is off.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $request->user()->update(['password' => $data['password']]);

        return back()->with('status', 'Password changed.');
    }
}
