<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Support\Passwords;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(): View
    {
        return view('users.index', [
            'users' => User::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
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

    public function destroy(Request $request, User $user): RedirectResponse
    {
        if ($request->user()->is($user)) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        $user->delete();

        Audit::log('user.delete', 'Deleted user '.$user->email);

        return redirect()->route('users.index')->with('status', 'The user '.$user->email.' is deleted.');
    }
}
