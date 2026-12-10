<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Services\SecurityGuard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PasswordSetupController extends Controller
{
    public function show(User $user): Response
    {
        abort_if($user->isSuspended(), 403, 'This account is suspended.');

        return Inertia::render('auth/SetPassword', [
            'name' => $user->name,
            'email' => $user->email,
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        abort_if($user->isSuspended(), 403, 'This account is suspended.');

        $data = $request->validate([
            'password' => ['required', 'string', 'max:120', 'confirmed'],
        ]);

        $error = app(SecurityGuard::class)->passwordError((string) $data['password']);

        if ($error !== null) {
            throw ValidationException::withMessages(['password' => $error]);
        }

        $user->forceFill(['password' => $data['password']])->save();

        ActivityLog::record(
            'user.password_set',
            $user->email.' set a new password from an invite link.',
            $user,
            [],
            $user->email,
            $user->id,
        );

        return to_route('login')->with('success', 'Your password is set. Sign in with it now.');
    }
}
