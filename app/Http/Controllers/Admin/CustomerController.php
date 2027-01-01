<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\AccountDeletion;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
     * Sign in as a customer so support can see the site and account as they see it.
     * The staff account is saved in the session and gets its login back on return.
     */
    public function impersonate(Request $request, User $user): RedirectResponse
    {
        $staff = $request->user();

        if (! $staff->isStaff()) {
            abort(403, 'This action is for staff only.');
        }

        if (session()->has('impersonator_id')) {
            return back()->with('error', 'You already view the site as a customer. Return to your account first.');
        }

        if ($user->id === $staff->id) {
            return back()->with('error', 'You cannot open your own account as a customer.');
        }

        if ($user->isStaff()) {
            return back()->with('error', 'Staff accounts cannot be opened as a customer.');
        }

        Activity::log('customer.impersonated', 'Opened the account of '.$user->name.' ('.$user->email.') as customer.', [
            'user_id' => $user->id,
        ]);

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('impersonator_id', $staff->id);
        $request->session()->put('impersonator_name', $staff->name);

        return redirect()->route('dashboard')->with('status', 'You are now viewing FreeNetly as '.$user->name.'. Use Return to admin to go back.');
    }

    /**
     * Leave the customer view and sign back in as the staff account.
     */
    public function stopImpersonating(Request $request): RedirectResponse
    {
        $adminId = $request->session()->pull('impersonator_id');
        $request->session()->pull('impersonator_name');

        if (! $adminId) {
            return redirect()->route('dashboard');
        }

        $admin = User::find($adminId);

        if (! $admin || ! $admin->isStaff()) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->with('error', 'The staff account is not available now.');
        }

        Auth::login($admin);
        $request->session()->regenerate();

        Activity::log('customer.impersonation_stopped', 'Stopped viewing as a customer and returned to the staff account.', [
            'staff_id' => $admin->id,
        ]);

        return redirect()->route('admin.customers.index')->with('status', 'You are back in the admin panel.');
    }

    /**
     * Accounts that asked to be deleted, plus accounts already deleted.
     */
    public function privacy(): View
    {
        return view('admin.customers.privacy', [
            'pending' => User::whereNotNull('deletion_requested_at')->orderBy('deletion_requested_at')->get(),
            'deleted' => User::whereNotNull('anonymized_at')->latest('anonymized_at')->limit(20)->get(),
        ]);
    }

    /**
     * Delete the personal details of a customer after they asked for it.
     */
    public function anonymize(Request $request, User $user): RedirectResponse
    {
        if (! $request->user()->isAdmin()) {
            return back()->with('error', 'Only an administrator can delete a customer account.');
        }

        if ($user->isStaff() || $user->id === $request->user()->id) {
            return back()->with('error', 'Staff accounts cannot be deleted here.');
        }

        if ($user->anonymized_at) {
            return back()->with('status', $user->name.' is already deleted.');
        }

        if (! $user->deletion_requested_at) {
            return back()->with('error', 'This customer did not ask to delete the account.');
        }

        $name = $user->name;
        $result = AccountDeletion::anonymize($user);

        Activity::log('customer.anonymized', 'Deleted the account of '.$name.' on customer request.', ['user_id' => $user->id], [
            'status' => ['old' => 'active', 'new' => 'deleted'],
        ]);

        return back()->with('status', $name.' is deleted. Personal details are removed, '.$result['orders'].' service(s) and '.$result['tickets'].' ticket(s) are closed, and '.$result['accounts'].' hosting account(s) are marked suspended.');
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
