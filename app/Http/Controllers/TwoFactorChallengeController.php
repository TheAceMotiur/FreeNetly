<?php

namespace App\Http\Controllers;

use App\Models\LoginEvent;
use App\Models\User;
use App\Services\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        $user = $this->pending($request);

        if (! $user instanceof User) {
            return to_route('login')->with('error', 'Sign in with your password first.');
        }

        return Inertia::render('auth/TwoFactor', [
            'email' => $user->email,
        ]);
    }

    public function store(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->pending($request);

        if (! $user instanceof User) {
            return to_route('login')->with('error', 'Sign in with your password first.');
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        if (! $twoFactor->verify($user, $data['code'])) {
            throw ValidationException::withMessages([
                'code' => 'That code is not correct. Use the next code, or a recovery code.',
            ]);
        }

        $remember = (bool) $request->session()->pull('two_factor_remember', false);
        $request->session()->forget('two_factor_id');

        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();

        $user->forceFill(['last_login_at' => now()])->save();
        LoginEvent::record($request, $user->email, true, $user);

        return redirect()->intended(route('dashboard'));
    }

    private function pending(Request $request): ?User
    {
        $id = $request->session()->get('two_factor_id');

        return $id === null ? null : User::query()->find($id);
    }
}
