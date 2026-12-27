<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));

        $users = $this->query($q)
            ->withCount(['orders', 'domains'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.customers.index', [
            'users' => $users,
            'q' => $q,
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $q = trim((string) $request->query('q', ''));
        $users = $this->query($q)->withCount(['orders', 'domains'])->latest()->get();

        return response()->streamDownload(function () use ($users) {
            $out = fopen('php://output', 'w');

            fputcsv($out, ['ID', 'Name', 'Email', 'Admin', 'Orders', 'Domains', 'Joined']);

            foreach ($users as $user) {
                fputcsv($out, [
                    $user->id,
                    $user->name,
                    $user->email,
                    $user->is_admin ? 'yes' : 'no',
                    $user->orders_count,
                    $user->domains_count,
                    $user->created_at->format('Y-m-d H:i'),
                ]);
            }

            fclose($out);
        }, 'customers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Change a customer role. Only administrators can do this.
     */
    public function updateRole(Request $request, User $user): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            return back()->with('error', 'Only an administrator can change roles.');
        }

        if ($user->id === $request->user()->id) {
            return back()->with('error', 'You cannot change your own role.');
        }

        $data = $request->validate([
            'role' => ['required', Rule::in(array_keys(User::ROLE_LABELS))],
        ]);

        $oldRole = $user->roleLabel();

        $user->update(['role' => $data['role']]);

        Activity::log('customer.role', $user->name.' is now '.$user->roleLabel().'.', ['user_id' => $user->id, 'role' => $user->roleName()], [
            'role' => ['old' => $oldRole, 'new' => $user->roleLabel()],
        ]);

        return back()->with('status', $user->name.' is now '.$user->roleLabel().'.');
    }

    /**
     * @return Builder<User>
     */
    private function query(string $q): Builder
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return User::query()
            ->when($q !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', $like)->orWhere('email', 'like', $like)));
    }
}
