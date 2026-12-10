<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Impersonation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ImpersonationController extends Controller
{
    /**
     * Return an administrator or a reseller to their own account.
     */
    public function destroy(Request $request, Impersonation $impersonation): RedirectResponse
    {
        $owner = $impersonation->stop($request);

        if (! $owner instanceof User) {
            return to_route('dashboard')->with('error', 'No account to return to.');
        }

        return ($owner->isAdmin() ? to_route('admin.users.index') : to_route('reseller.clients.index'))
            ->with('success', 'You are back in your own account.');
    }
}
