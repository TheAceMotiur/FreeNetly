<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\User;
use App\Models\WhmPackage;
use App\Services\FreeNetlyClient;
use App\Support\Activity;
use App\Support\HostingAccountSync;
use App\Support\UsageAlerts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class HostingAccountController extends Controller
{
    public function index(Request $request, FreeNetlyClient $freenetly): View
    {
        // Refresh the saved panel usernames from the panel before the list is built.
        if ($freenetly->configured()) {
            HostingAccountSync::usernames($freenetly);
        }

        $raw = (string) $request->query('status', '');
        $status = in_array($raw, HostingAccount::STATUSES, true) ? $raw : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $accounts = HostingAccount::with('user')
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($like) {
                $query->where(function ($inner) use ($like) {
                    $inner->where('domain', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like)
                        ->orWhere('package', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like));
                });
            })
            ->latest('id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.hosting-accounts.index', [
            'accounts' => $accounts,
            'status' => $status,
            'q' => $q,
            'counts' => HostingAccount::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'users' => User::orderBy('name')->get(['id', 'name', 'email']),
            'nearLimit' => UsageAlerts::nearLimit(),
        ]);
    }

    /**
     * Refresh disk usage from the panel and send the 80% / 90% emails now.
     */
    public function usageCheck(): RedirectResponse
    {
        $result = UsageAlerts::run();

        Activity::log('hosting.usage_checked', 'Checked disk usage for '.$result['checked'].' account(s): '.$result['alerts'].' alert(s) sent.', $result);

        return back()->with('status', 'Disk usage checked for '.$result['checked'].' account(s). '.$result['alerts'].' alert email(s) sent. '.$result['near_limit'].' account(s) are near the limit.');
    }

    public function import(FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly / WHM panel first in Integrations.');
        }

        try {
            $rows = $freenetly->accounts();
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Import failed. '.$exception->getMessage());
        }

        $created = 0;
        $updated = 0;
        $linked = 0;
        $skipped = 0;

        foreach ($rows as $row) {
            $remoteId = trim((string) ($row['id'] ?? ''));
            $domain = strtolower(trim((string) ($row['domain'] ?? '')));

            if ($remoteId === '' || $domain === '') {
                $skipped++;

                continue;
            }

            $email = strtolower(trim((string) ($row['email'] ?? '')));
            $package = $row['package'] ?? '';
            $package = is_array($package) ? (string) ($package['name'] ?? '') : (string) $package;
            $suspended = ! empty($row['suspended_at']);

            $account = HostingAccount::firstOrNew(['remote_id' => $remoteId]);
            $isNew = ! $account->exists;

            $startedAt = null;

            if (! empty($row['started_at'])) {
                try {
                    $startedAt = Carbon::parse((string) $row['started_at']);
                } catch (\Throwable) {
                    $startedAt = null;
                }
            }

            $account->fill([
                'username' => (string) ($row['username'] ?? $row['name'] ?? $row['user'] ?? $remoteId),
                'domain' => $domain,
                'email' => $email !== '' ? $email : null,
                'package' => trim($package) !== '' ? trim($package) : null,
                'ip' => trim((string) ($row['ip'] ?? '')) ?: null,
                'theme' => trim((string) ($row['theme'] ?? '')) ?: null,
                'disk_used' => trim((string) ($row['disk_used'] ?? '')) ?: null,
                'disk_limit' => trim((string) ($row['disk_limit'] ?? '')) ?: null,
                'owner' => trim((string) ($row['owner'] ?? '')) ?: null,
                'status' => $suspended ? 'suspended' : 'active',
                'suspended_at' => $suspended ? ($account->suspended_at ?? now()) : null,
                'suspend_reason' => $suspended ? (trim((string) ($row['suspend_reason'] ?? '')) ?: null) : null,
                'started_at' => $startedAt,
                'last_synced_at' => now(),
            ]);

            if (! $account->user_id) {
                $account->user_id = $this->matchUser($email, $domain);

                if ($account->user_id) {
                    $linked++;
                }
            }

            $account->save();
            $isNew ? $created++ : $updated++;
        }

        Activity::log('hosting.accounts.imported', 'Imported hosting accounts from the panel: '.$created.' new, '.$updated.' updated.', [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        $message = 'Import finished: '.$created.' new, '.$updated.' updated, '.$linked.' linked to customers.';

        if ($skipped > 0) {
            $message .= ' '.$skipped.' skipped (missing username or domain).';
        }

        return redirect()->route('admin.hosting-accounts.index')->with('status', $message);
    }

    public function assign(Request $request, HostingAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $userId = $data['user_id'] ?? null;
        $account->update(['user_id' => $userId]);

        if (! $userId) {
            Activity::log('hosting.account.unassigned', 'Account '.$account->domain.' is no longer linked to a customer.', ['account_id' => $account->id]);

            return back()->with('status', 'Account '.$account->domain.' is now unassigned.');
        }

        $user = User::find($userId);
        Activity::log('hosting.account.assigned', 'Account '.$account->domain.' is assigned to '.($user->name ?? 'a customer').'.', ['account_id' => $account->id, 'user_id' => $userId]);

        return back()->with('status', 'Account '.$account->domain.' is assigned to '.($user->name ?? 'the customer').'.');
    }

    public function suspend(HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly / WHM panel first in Integrations.');
        }

        try {
            $message = $freenetly->suspendAccount($account->remote_id);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $account->update(['status' => 'suspended', 'suspended_at' => now()]);
        Activity::log('hosting.account.suspended', 'Hosting account '.$account->domain.' is suspended.', ['account_id' => $account->id]);

        return back()->with('status', $message);
    }

    public function resume(HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly / WHM panel first in Integrations.');
        }

        try {
            $message = $freenetly->resumeAccount($account->remote_id);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $account->update(['status' => 'active', 'suspended_at' => null]);
        Activity::log('hosting.account.resumed', 'Hosting account '.$account->domain.' is resumed.', ['account_id' => $account->id]);

        return back()->with('status', $message);
    }

    /**
     * Panel details of one account: sites, databases, mailboxes and disk use.
     */
    public function show(HostingAccount $account, FreeNetlyClient $freenetly): View|RedirectResponse
    {
        if (! $freenetly->configured()) {
            return redirect()->route('admin.hosting-accounts.index')->with('error', 'Connect the FreeNetly panel first in Integrations.');
        }

        try {
            $details = $freenetly->accountDetails($account->remote_id);
        } catch (IntegrationException $exception) {
            return redirect()->route('admin.hosting-accounts.index')->with('error', $exception->getMessage());
        }

        return view('admin.hosting-accounts.show', [
            'account' => $account,
            'details' => $details,
            'packages' => WhmPackage::orderBy('name')->pluck('name'),
        ]);
    }

    /**
     * Open the user panel or webmail of one account with a one-time link.
     */
    public function login(HostingAccount $account, string $service, FreeNetlyClient $freenetly): RedirectResponse
    {
        if (! in_array($service, ['panel', 'webmail'], true)) {
            abort(404);
        }

        if ($account->isSuspended()) {
            return back()->with('error', 'The account '.$account->domain.' is suspended. Resume it first.');
        }

        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly panel first in Integrations.');
        }

        try {
            $login = $freenetly->loginUrl(
                $account->username ?: $account->remote_id,
                $service === 'webmail' ? 'webmail' : 'cpanel',
                $account->remote_id
            );
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Auto login failed. '.$exception->getMessage());
        }

        return redirect()->away($login['url']);
    }

    /**
     * Move the account to another synced panel package.
     */
    public function changePackage(Request $request, HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        $packages = WhmPackage::orderBy('name')->pluck('name')->all();

        if ($packages === []) {
            return back()->with('error', 'No packages are synced. Use "Sync packages" in Integrations first.');
        }

        $data = $request->validate([
            'package' => ['required', 'string', Rule::in($packages)],
        ]);

        try {
            $reply = $freenetly->changePackage($account->remote_id, $data['package']);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $account->update(['package' => $data['package'], 'last_synced_at' => now()]);
        Activity::log('hosting.account.package', 'Changed the panel package of '.$account->domain.' to '.$data['package'].'.', ['account_id' => $account->id]);

        return back()->with('status', (string) ($reply['message'] ?? 'The package of '.$account->domain.' is changed to '.$data['package'].'.'));
    }

    /**
     * Make a new panel password and send it to the account email.
     */
    public function password(HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        try {
            $reply = $freenetly->resetAccountPassword($account->remote_id);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        Activity::log('hosting.account.password', 'Set a new panel password for '.$account->domain.'.', ['account_id' => $account->id]);

        $message = $reply['message'];

        if ($reply['password'] !== '') {
            $message .= ' The panel could not send mail. New password: '.$reply['password'];
        }

        return back()->with('status', $message);
    }

    /**
     * Make a one-time password reset link for the user panel.
     */
    public function resetLink(HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        try {
            $url = $freenetly->passwordResetLink($account->remote_id);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        Activity::log('hosting.account.reset_link', 'Created a panel reset link for '.$account->domain.'.', ['account_id' => $account->id]);

        return back()
            ->with('status', 'Reset link for '.$account->domain.' is ready. Copy it and send it to the customer.')
            ->with('reset_link', $url);
    }

    /**
     * Remove the account on the panel, then remove the local record.
     */
    public function terminate(Request $request, HostingAccount $account, FreeNetlyClient $freenetly): RedirectResponse
    {
        $deleteFiles = $request->boolean('delete_files');

        try {
            $message = $freenetly->terminateAccount($account->remote_id, $deleteFiles);
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        $domain = $account->domain;
        $account->delete();
        Activity::log('hosting.account.terminated', 'Hosting account '.$domain.' is removed from the panel. '.($deleteFiles ? 'Site files deleted.' : 'Site files archived.'), []);

        return redirect()->route('admin.hosting-accounts.index')
            ->with('status', $message.($deleteFiles ? ' Site files are deleted.' : ' Site files are archived.'));
    }

    /**
     * Suspend, resume or remove several accounts on the panel in one action.
     */
    public function bulk(Request $request, FreeNetlyClient $freenetly): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:suspend,resume,terminate'],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Tick at least one account.',
            'ids.min' => 'Tick at least one account.',
        ]);

        if (! $freenetly->configured()) {
            return back()->with('error', 'Connect the FreeNetly panel first in Integrations.');
        }

        $accounts = HostingAccount::whereIn('id', $data['ids'])->get();
        $done = 0;
        $errors = [];

        foreach ($accounts as $account) {
            try {
                if ($data['action'] === 'suspend') {
                    $freenetly->suspendAccount($account->remote_id);
                    $account->update(['status' => 'suspended', 'suspended_at' => now()]);
                } elseif ($data['action'] === 'resume') {
                    $freenetly->resumeAccount($account->remote_id);
                    $account->update(['status' => 'active', 'suspended_at' => null]);
                } else {
                    $freenetly->terminateAccount($account->remote_id, $request->boolean('delete_files'));
                    $account->delete();
                }

                $done++;
            } catch (IntegrationException $exception) {
                $errors[] = $account->domain.': '.$exception->getMessage();
            }
        }

        Activity::log('hosting.account.bulk', 'Bulk action '.$data['action'].' on '.$done.' hosting account(s).', [
            'action' => $data['action'],
            'done' => $done,
        ]);

        $label = ['suspend' => 'suspended', 'resume' => 'resumed', 'terminate' => 'removed from the panel'][$data['action']];
        $response = back()->with('status', $done.' account(s) are '.$label.'.');

        if ($errors !== []) {
            $response = $response->with('error', implode(' | ', $errors));
        }

        return $response;
    }

    public function destroy(HostingAccount $account): RedirectResponse
    {
        $domain = $account->domain;
        $account->delete();
        Activity::log('hosting.account.deleted', 'Removed imported account '.$domain.' from FreeNetly.');

        return back()->with('status', 'Account '.$domain.' is removed from FreeNetly. The account on the panel is not changed.');
    }

    /**
     * Try to link an imported account to a FreeNetly customer by email, then by domain owner.
     */
    private function matchUser(string $email, string $domain): ?int
    {
        if ($email !== '') {
            $userId = User::where('email', $email)->value('id');

            if ($userId) {
                return (int) $userId;
            }
        }

        $userId = Domain::where('name', $domain)->value('user_id');

        return $userId ? (int) $userId : null;
    }
}
