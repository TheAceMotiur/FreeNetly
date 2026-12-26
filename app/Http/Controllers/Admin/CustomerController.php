<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(): View
    {
        return view('admin.customers.index', [
            'users' => User::withCount(['orders', 'domains'])->latest()->paginate(15),
        ]);
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot change your own admin access.');
        }

        $user->update(['is_admin' => ! $user->is_admin]);

        return back()->with('status', $user->name.($user->is_admin ? ' is now an administrator.' : ' is no longer an administrator.'));
    }
}
