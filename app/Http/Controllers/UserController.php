<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\RecoveryCodes;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Panel users: administrators and operators. Hosting accounts live on the
 * Accounts page and have their own lifecycle, so this page does not show
 * them and cannot change them.
 */
class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $role = (string) $request->query('role', '');

        $users = User::query()
            ->whereNull('domain')
            ->whereNull('package_id')
            ->when($search !== '', fn ($query) => $query->where(fn ($inner) => $inner
                ->where('name', 'like', '%'.$search.'%')
                ->orWhere('email', 'like', '%'.$search.'%')
                ->orWhere('system_username', 'like', '%'.$search.'%')));

        if (in_array($role, ['admin', 'operator'], true)) {
            $users->where('role', $role);
        }

        return view('users.index', [
            'users' => $users->orderBy('name')->paginate(50)->withQueryString(),
            'search' => $search,
            'role' => $role,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')],
            'password' => Passwords::rules(),
            'role' => ['required', 'in:admin,operator'],
        ]);

        $user = User::create([...$data, 'must_change_password' => true]);

        Audit::log('user.create', 'Added user '.$user->email.' with role '.$user->role);

        return redirect()->route('users.index')->with('status', 'The user '.$user->email.' is added.');
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->panelUser($user);

        if ($user->isSystemUser()) {
            return back()->with('error', 'This login uses a server user. Manage the account on the server.');
        }

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $rules = [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', 'in:admin,operator'],
        ];

        // Check the new password before anything is saved.
        if ($request->filled('password')) {
            $rules['password'] = Passwords::rules();
        }

        $data = $request->validate($rules);

        if ($request->user()->is($user) && $data['role'] !== $user->role) {
            return back()->with('error', 'You cannot change your own role.');
        }

        if ($user->role === 'admin' && $data['role'] !== 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'The panel needs one admin. Add another admin first.');
        }

        $changes = [
            'name' => $data['name'],
            'email' => $data['email'],
            'role' => $data['role'],
        ];

        // A password is changed only when the admin typed one.
        if (filled($data['password'] ?? null)) {
            $changes['password'] = $data['password'];
            $changes['must_change_password'] = true;
            $changes['remember_token'] = Str::random(60);
        }

        $user->update($changes);

        Audit::log('user.update', 'Changed user '.$user->email.' with role '.$user->role);

        return redirect()->route('users.index')->with('status', 'The user '.$user->email.' is saved.');
    }

    /**
     * Clear two factor when the phone of a user is lost or replaced.
     */
    public function resetTwoFactor(Request $request, User $user): RedirectResponse
    {
        $this->panelUser($user);

        if (! $user->hasTwoFactor()) {
            return back()->with('error', 'Two factor is not on for '.$user->email.'.');
        }

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ])->save();
        RecoveryCodes::clear($user);

        Audit::log('user.two_factor_reset', 'Cleared two factor for '.$user->email);

        return redirect()->route('users.index')
            ->with('status', 'Two factor is off for '.$user->email.'. The user signs in with the password and sets it up again.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $this->panelUser($user);

        if ($user->isSystemUser()) {
            return back()->with('error', 'This login uses a server user. Manage the account on the server.');
        }

        if ($request->user()->is($user)) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($user->role === 'admin' && User::where('role', 'admin')->count() <= 1) {
            return back()->with('error', 'The panel needs one admin. Add another admin first.');
        }

        $user->delete();

        Audit::log('user.delete', 'Deleted user '.$user->email);

        return redirect()->route('users.index')->with('status', 'The user '.$user->email.' is deleted.');
    }

    /**
     * A hosting account belongs to the Accounts page, not to this page.
     */
    private function panelUser(User $user): void
    {
        abort_if($user->domain !== null || $user->package_id !== null, 404);
    }
}
