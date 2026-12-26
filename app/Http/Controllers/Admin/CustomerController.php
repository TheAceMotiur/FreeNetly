<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $users = User::withCount(['orders', 'domains'])
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', [
            'users' => $users,
            'q' => $q,
        ]);
    }

    public function toggleAdmin(Request $request, User $user): RedirectResponse
    {
        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot change your own admin access.');
        }

        $user->update(['is_admin' => ! $user->is_admin]);
        Activity::log('customer.admin', $user->name.($user->is_admin ? ' became an administrator.' : ' lost administrator access.'), ['user_id' => $user->id]);

        return back()->with('status', $user->name.($user->is_admin ? ' is now an administrator.' : ' is no longer an administrator.'));
    }
}
