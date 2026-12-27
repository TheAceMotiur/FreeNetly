<?php

namespace App\Http\Controllers;

use App\Support\AccountDeletion;
use App\Support\Activity;
use App\Support\TwoFactor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('profile.edit', [
            'user' => $request->user(),
            'backupCodes' => session('totp_backup_codes', []),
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

    /**
     * Start setting up an authenticator app: save a new secret, waiting for
     * the first code to prove the app works.
     */
    public function startTotp(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'The current password is wrong.',
        ]);

        $user = $request->user();

        if ($user->hasTotp()) {
            return back()->with('status', 'An authenticator app is already on for your account.');
        }

        $user->forceFill([
            'two_factor_secret' => TwoFactor::generateSecret(),
            'two_factor_confirmed_at' => null,
            'two_factor_backup_codes' => null,
        ])->save();

        return back()->with('status', 'Add the key below to your authenticator app, then enter the 6-digit code to turn it on.');
    }

    /**
     * Check the first code from the app and turn the authenticator on.
     */
    public function confirmTotp(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ], [
            'code.required' => 'Enter the 6-digit code from your authenticator app.',
        ]);

        $user = $request->user();

        if (blank($user->two_factor_secret) || $user->hasTotp()) {
            return back()->with('error', 'Start the authenticator setup first.');
        }

        if (! TwoFactor::verify((string) $user->two_factor_secret, $data['code'])) {
            return back()->withErrors(['code' => 'This code is wrong. Check the time on your phone and try the newest code.']);
        }

        $codes = TwoFactor::backupCodes(8);

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_backup_codes' => TwoFactor::hashBackupCodes($codes),
        ])->save();

        return redirect()->route('profile.edit')
            ->with('status', 'Authenticator app is on. From now on, log in with a code from the app.')
            ->with('totp_backup_codes', $codes);
    }

    public function disableTotp(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'The current password is wrong.',
        ]);

        $user = $request->user();

        if (! $user->hasTotp() && blank($user->two_factor_secret)) {
            return back()->with('status', 'No authenticator app is set up.');
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_backup_codes' => null,
        ])->save();

        return back()->with('status', 'The authenticator app is off for your account.'.($user->isStaff() ? ' Staff accounts still get an email code.' : ''));
    }

    /**
     * Make a new set of backup codes. Old codes stop working.
     */
    public function newBackupCodes(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'The current password is wrong.',
        ]);

        $user = $request->user();

        if (! $user->hasTotp()) {
            return back()->with('error', 'Turn on the authenticator app first.');
        }

        $codes = TwoFactor::backupCodes(8);
        $user->forceFill(['two_factor_backup_codes' => TwoFactor::hashBackupCodes($codes)])->save();

        return redirect()->route('profile.edit')
            ->with('status', 'New backup codes are ready. The old codes no longer work.')
            ->with('totp_backup_codes', $codes);
    }

    /**
     * Download all personal data as one JSON file.
     */
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $data = AccountDeletion::export($user);

        Activity::log('account.exported', 'Account data export downloaded.');

        return response()->streamDownload(function () use ($data) {
            echo json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, 'onenetly-account-'.$user->id.'.json', ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    /**
     * Ask staff to delete the account and personal data.
     */
    public function requestDeletion(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
        ], [
            'current_password.current_password' => 'The current password is wrong.',
        ]);

        $user = $request->user();

        if ($user->isStaff()) {
            return back()->with('error', 'Staff accounts cannot be deleted from the profile page.');
        }

        if ($user->deletion_requested_at) {
            return back()->with('status', 'Your delete request is already waiting for our team.');
        }

        $user->forceFill(['deletion_requested_at' => now()])->save();

        Activity::log('account.delete_requested', $user->name.' asked to delete their account.', ['user_id' => $user->id]);

        return back()->with('status', 'Your delete request is sent. Our team deletes the account and personal data soon. Download your data first if you need a copy.');
    }

    public function cancelDeletion(Request $request): RedirectResponse
    {
        $user = $request->user();

        if (! $user->deletion_requested_at) {
            return back()->with('status', 'There is no open delete request.');
        }

        $user->forceFill(['deletion_requested_at' => null])->save();

        return back()->with('status', 'Your delete request is cancelled. Your account stays open.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        DB::transaction(fn () => $request->user()->update(['password' => $data['password']]));

        return back()->with('status', 'Password changed.');
    }
}
