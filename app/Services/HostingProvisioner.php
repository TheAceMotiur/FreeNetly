<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Support\Notifier;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Create and resume hosting accounts on the WHM / FreeNetly panel for
 * paid hosting orders.
 */
class HostingProvisioner
{
    public function __construct(private FreeNetlyClient $freenetly) {}

    /**
     * Make sure the order's domain has an active hosting account on the panel.
     * Creates the account with the package picked on the hosting plan when no
     * account exists yet.
     *
     * @return array<string, mixed>
     */
    public function ensureActive(Order $order): array
    {
        $info = ['synced_at' => now()->toIso8601String()];

        if (! $this->freenetly->configured()) {
            return $info + ['status' => 'not_configured'];
        }

        $domain = strtolower(trim((string) $order->domain));

        if ($domain === '') {
            return $info + ['status' => 'no_domain', 'message' => 'The order has no domain to match in the panel.'];
        }

        $accounts = $this->freenetly->accounts();
        $account = null;

        foreach ($accounts as $row) {
            if (strtolower(trim((string) ($row['domain'] ?? ''))) === $domain) {
                $account = $row;
                break;
            }
        }

        if ($account) {
            $id = (string) ($account['id'] ?? '');
            $package = $account['package'] ?? '';

            $this->syncRecord($order, [
                'remote_id' => $id,
                'username' => (string) ($account['username'] ?? $account['name'] ?? $account['user'] ?? $id),
                'domain' => $domain,
                'email' => (string) ($account['email'] ?? ''),
                'package' => is_array($package) ? (string) ($package['name'] ?? '') : (string) $package,
                'ip' => (string) ($account['ip'] ?? ''),
                'started_at' => $account['started_at'] ?? null,
            ]);

            if (($account['suspended_at'] ?? null) !== null) {
                $this->freenetly->resumeAccount($id);

                return $info + [
                    'status' => 'resumed',
                    'domain' => $domain,
                    'account_id' => $id,
                    'message' => 'Hosting account '.$domain.' is resumed on the panel.',
                ];
            }

            return $info + [
                'status' => 'already_active',
                'domain' => $domain,
                'account_id' => $id,
                'message' => 'Hosting account '.$domain.' is already active on the panel.',
            ];
        }

        $plan = $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
        $package = trim((string) ($plan?->whm_package ?? ''));

        if ($package === '') {
            return $info + [
                'status' => 'account_missing',
                'domain' => $domain,
                'message' => 'No panel account matches '.$domain.'. Pick a WHM package on the hosting plan (Admin → Hosting plans), then activate the order again.',
            ];
        }

        $order->loadMissing('user');

        $taken = array_map(
            fn (array $row): string => strtolower(trim((string) ($row['username'] ?? $row['name'] ?? ''))),
            array_filter($accounts, 'is_array')
        );
        $username = $this->username($domain, $taken);
        $password = Str::password(20);

        $created = $this->freenetly->createAccount([
            'domain' => $domain,
            'username' => $username,
            'name' => (string) ($order->user->name ?? $username),
            'email' => (string) ($order->user->email ?? ''),
            'password' => $password,
            'package' => $package,
        ]);

        $accountId = (string) ($created['id'] ?? $username);

        $record = $this->syncRecord($order, [
            'remote_id' => $accountId,
            'username' => (string) ($created['username'] ?? $username),
            'domain' => $domain,
            'email' => (string) ($created['email'] ?? $order->user->email ?? ''),
            'package' => (string) ($created['package'] ?? $package),
            'ip' => (string) ($created['ip'] ?? ''),
            'started_at' => now()->toDateTimeString(),
        ]);

        // Send the login details to the customer as soon as the account is ready.
        $mailed = Notifier::hostingReady($record, $password, $order);

        return $info + [
            'status' => 'created',
            'domain' => $domain,
            'account_id' => $accountId,
            'username' => $username,
            'package' => $package,
            'message' => 'Hosting account '.$domain.' is created on the panel with the '.$package.' package.'
                .($mailed ? ' The login details are sent to the customer by email.' : ' The login email is not sent. Check the mail settings.'),
        ];
    }

    /**
     * Move the order's panel account to the package of its current plan.
     * Used after a paid upgrade or after a scheduled downgrade takes effect.
     *
     * @return array<string, mixed>
     */
    public function changePackage(Order $order): array
    {
        $info = ['synced_at' => now()->toIso8601String()];

        if (! $this->freenetly->configured()) {
            return $info + ['status' => 'not_configured', 'message' => 'The panel is not configured in Integrations.'];
        }

        $domain = strtolower(trim((string) $order->domain));

        if ($domain === '') {
            return $info + ['status' => 'no_domain', 'message' => 'The order has no domain to match in the panel.'];
        }

        $plan = $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
        $package = trim((string) ($plan?->whm_package ?? ''));

        if ($package === '') {
            return $info + [
                'status' => 'no_package',
                'domain' => $domain,
                'message' => 'No panel package is picked on the '.($plan?->name ?? 'new').' plan. Pick one in Admin → Hosting plans, then change the package for '.$domain.' on the panel.',
            ];
        }

        // The local record has the panel account id. Skip the account list
        // read when it is there; fall back to the panel list when it is not.
        $record = HostingAccount::whereRaw('lower(domain) = ?', [$domain])->first();

        if ($record && trim((string) $record->remote_id) !== '') {
            $id = trim((string) $record->remote_id);
            $current = trim((string) $record->package);
        } else {
            $account = $this->freenetly->findAccountByDomain($domain);

            if (! $account) {
                return $info + [
                    'status' => 'account_missing',
                    'domain' => $domain,
                    'message' => 'No panel account matches '.$domain.'. The plan changed, but the panel package did not change.',
                ];
            }

            $id = (string) ($account['id'] ?? '');
            $currentRaw = $account['package'] ?? '';
            $current = is_array($currentRaw) ? (string) ($currentRaw['name'] ?? '') : (string) $currentRaw;
        }

        if (strcasecmp($current, $package) === 0) {
            $this->updateRecordPackage($id, $order->user_id, $package);

            return $info + [
                'status' => 'unchanged',
                'domain' => $domain,
                'account_id' => $id,
                'package' => $package,
                'message' => 'Hosting account '.$domain.' already uses the '.$package.' package on the panel.',
            ];
        }

        try {
            $reply = $this->freenetly->changePackage($id, $package);
        } catch (IntegrationException $exception) {
            return $info + [
                'status' => 'failed',
                'domain' => $domain,
                'account_id' => $id,
                'package' => $package,
                'message' => "The plan changed, but the panel package for {$domain} did not change to {$package}. ".$exception->getMessage(),
            ];
        }

        // Take the package and account id from the panel reply, so the local
        // record matches the panel without another account list read.
        $changedPackage = $package;
        $remoteId = $id;
        $replyAccount = $reply['account'] ?? null;

        if (is_array($replyAccount)) {
            $replyId = trim((string) ($replyAccount['id'] ?? ''));

            if ($replyId !== '') {
                $remoteId = $replyId;
            }

            $replyRaw = $replyAccount['package'] ?? '';
            $replyName = is_array($replyRaw) ? trim((string) ($replyRaw['name'] ?? '')) : trim((string) $replyRaw);

            if ($replyName !== '') {
                $changedPackage = $replyName;
            }
        }

        $this->updateRecordPackage($remoteId, $order->user_id, $changedPackage);

        return $info + [
            'status' => 'changed',
            'domain' => $domain,
            'account_id' => $remoteId,
            'package' => $changedPackage,
            'message' => 'Hosting account '.$domain.' uses the '.$changedPackage.' package on the panel now.',
        ];
    }

    private function updateRecordPackage(string $remoteId, int $userId, string $package): void
    {
        $record = HostingAccount::where('remote_id', $remoteId)->first();

        if (! $record) {
            return;
        }

        $record->fill([
            'user_id' => $record->user_id ?: $userId,
            'package' => $package,
            'last_synced_at' => now(),
        ]);

        $record->save();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function syncRecord(Order $order, array $data): HostingAccount
    {
        $record = HostingAccount::firstOrNew(['remote_id' => (string) $data['remote_id']]);

        $startedAt = $record->started_at;

        if (! empty($data['started_at'])) {
            try {
                $startedAt = Carbon::parse((string) $data['started_at']);
            } catch (\Throwable) {
                // Keep the saved date.
            }
        }

        $record->fill([
            'user_id' => $record->user_id ?: $order->user_id,
            'username' => (string) $data['username'],
            'domain' => (string) $data['domain'],
            'email' => trim((string) ($data['email'] ?? '')) ?: null,
            'package' => trim((string) ($data['package'] ?? '')) ?: null,
            'ip' => trim((string) ($data['ip'] ?? '')) ?: null,
            'status' => 'active',
            'suspended_at' => null,
            'suspend_reason' => null,
            'started_at' => $startedAt ?? now(),
            'last_synced_at' => now(),
        ]);

        $record->save();

        return $record;
    }

    /**
     * Make a panel username from the first 6 characters of the domain name.
     * Use letters and numbers only. Start with a letter. Add a number when
     * the name is already used.
     *
     * @param  list<string>  $taken  panel usernames that are already used
     */
    private function username(string $domain, array $taken = []): string
    {
        $label = explode('.', $domain)[0];
        $base = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $label));

        if ($base === '') {
            $base = 'site';
        }

        if (! ctype_alpha($base[0])) {
            $base = 'u'.$base;
        }

        $base = substr($base, 0, 6);

        while (strlen($base) < 3) {
            $base .= '0';
        }

        $used = array_flip(array_map('strtolower', array_filter($taken)));

        foreach (HostingAccount::pluck('username') as $name) {
            $used[strtolower(trim((string) $name))] = true;
        }

        $candidate = $base;
        $number = 1;

        while (isset($used[strtolower($candidate)])) {
            $number++;
            $candidate = substr($base, 0, 32 - strlen((string) $number)).$number;
        }

        return $candidate;
    }
}
