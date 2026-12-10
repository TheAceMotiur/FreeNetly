<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * An administrator or a reseller works in another account. The audit log keeps
 * both names, and the session keeps the way back.
 */
class Impersonation
{
    public function start(Request $request, User $actor, User $target): void
    {
        ActivityLog::record(
            'auth.impersonated',
            $actor->email.' started working as '.$target->email.'.',
            $target,
            [],
            $actor->email,
            $actor->id,
        );

        $request->session()->put('impersonator_id', $actor->getKey());
        Auth::guard('web')->login($target);
        $request->session()->regenerate();
    }

    /**
     * Return to the account that started the sign-in, or null when there is none.
     */
    public function stop(Request $request): ?User
    {
        $id = $request->session()->get('impersonator_id');
        $owner = is_int($id) || is_string($id) ? User::query()->find($id) : null;

        if (! $owner instanceof User || ! $owner->canCreateClients()) {
            $request->session()->forget('impersonator_id');

            return null;
        }

        $acting = $request->user();

        ActivityLog::record(
            'auth.impersonation_stopped',
            $owner->email.' stopped working as '.($acting?->email ?? 'an account').'.',
            $acting,
            [],
            $owner->email,
            $owner->id,
        );

        $request->session()->forget('impersonator_id');
        Auth::guard('web')->login($owner);
        $request->session()->regenerate();

        return $owner;
    }
}
