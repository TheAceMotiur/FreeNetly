<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Services\NameSiloClient;
use App\Support\Activity;
use App\Support\DomainSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Domain management console: DNS records, nameservers, registrar lock,
 * WHOIS privacy, auto-renew, transfer code and refresh from NameSilo.
 */
class DomainManageController extends Controller
{
    public function show(Request $request, Domain $domain, NameSiloClient $client, DomainSync $sync): View
    {
        $this->authorizeDomain($request, $domain);

        $managed = $client->configured() && $domain->registrar === 'namesilo';
        $details = null;
        $records = [];
        $nameservers = [];
        $error = null;
        $dnsError = null;

        if ($managed && $domain->status === 'active') {
            try {
                $details = $sync->refresh($domain);
                $domain->refresh();
                $nameservers = $this->nameserverList($details);
            } catch (IntegrationException $exception) {
                $error = $exception->getMessage();
            }

            try {
                $records = $client->dnsRecords($domain->name);
            } catch (IntegrationException $exception) {
                $dnsError = $exception->getMessage();
            }

            foreach ($records as $index => $record) {
                $records[$index]['host_relative'] = $this->relativeHost($domain, $record['host']);
            }
        } elseif (! $client->configured()) {
            $error = 'NameSilo is not connected. Add the API key in Admin → Integrations to manage this domain here.';
        } elseif ($domain->registrar !== 'namesilo') {
            $error = 'This domain is not registered at NameSilo, so it cannot be managed here.';
        } elseif ($domain->status !== 'active') {
            $error = 'This domain is not active yet. Management opens when the domain is active.';
        }

        return view('domains.manage', [
            'domain' => $domain,
            'managed' => $managed && $domain->status === 'active',
            'details' => $details,
            'records' => $records,
            'nameservers' => $nameservers,
            'error' => $error,
            'dnsError' => $dnsError,
            'isStaff' => $request->user()->isAdmin(),
            'registrar' => $this->registrarFlags($details),
        ]);
    }

    public function addDnsRecord(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->withInput()->with('error', $error);
        }

        $data = $request->validate([
            'rrtype' => ['required', Rule::in(['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'])],
            'rrhost' => ['nullable', 'string', 'max:255'],
            'rrvalue' => ['required', 'string', 'max:2048'],
            'rrdistance' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'rrttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
        ]);

        $record = [
            'rrtype' => $data['rrtype'],
            'rrhost' => $this->hostForApi($domain, (string) ($data['rrhost'] ?? '')),
            'rrvalue' => trim($data['rrvalue']),
        ];

        if (($data['rrdistance'] ?? null) !== null) {
            $record['rrdistance'] = (string) $data['rrdistance'];
        }

        if (($data['rrttl'] ?? null) !== null) {
            $record['rrttl'] = (string) $data['rrttl'];
        }

        try {
            $client->addDnsRecord($domain->name, $record);
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'DNS record was not added. '.$exception->getMessage());
        }

        Activity::log('domain.dns_added', 'Added a '.$data['rrtype'].' record on '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'The '.$data['rrtype'].' record is added to '.$domain->name.'.');
    }

    public function updateDnsRecord(Request $request, Domain $domain, string $record, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->withInput()->with('error', $error);
        }

        $data = $request->validate([
            'rrhost' => ['nullable', 'string', 'max:255'],
            'rrvalue' => ['required', 'string', 'max:2048'],
            'rrdistance' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'rrttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
        ]);

        $payload = [
            'rrhost' => $this->hostForApi($domain, (string) ($data['rrhost'] ?? '')),
            'rrvalue' => trim($data['rrvalue']),
        ];

        if (($data['rrdistance'] ?? null) !== null) {
            $payload['rrdistance'] = (string) $data['rrdistance'];
        }

        if (($data['rrttl'] ?? null) !== null) {
            $payload['rrttl'] = (string) $data['rrttl'];
        }

        try {
            $client->updateDnsRecord($domain->name, $record, $payload);
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'DNS record was not changed. '.$exception->getMessage());
        }

        Activity::log('domain.dns_updated', 'Changed a DNS record on '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'The DNS record on '.$domain->name.' is updated.');
    }

    public function deleteDnsRecord(Request $request, Domain $domain, string $record, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        try {
            $client->deleteDnsRecord($domain->name, $record);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'DNS record was not deleted. '.$exception->getMessage());
        }

        Activity::log('domain.dns_deleted', 'Deleted a DNS record on '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'The DNS record is deleted from '.$domain->name.'.');
    }

    public function nameservers(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->withInput()->with('error', $error);
        }

        $data = $request->validate([
            'ns' => ['required', 'array', 'min:2', 'max:13'],
            'ns.*' => ['nullable', 'string', 'max:255', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i'],
        ], [
            'ns.*.regex' => 'Enter nameservers like ns1.example.com.',
        ]);

        $nameservers = array_values(array_unique(array_filter(
            array_map(fn ($value): string => strtolower(trim((string) $value)), (array) $data['ns']),
            fn (string $value): bool => $value !== ''
        )));

        if (count($nameservers) < 2) {
            throw ValidationException::withMessages(['ns' => 'Enter at least two different nameservers.']);
        }

        try {
            $client->changeNameservers($domain->name, $nameservers);
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'Nameservers were not changed. '.$exception->getMessage());
        }

        Activity::log('domain.nameservers', 'Changed nameservers of '.$domain->name.' to '.implode(', ', $nameservers).'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'The nameservers of '.$domain->name.' are changed.');
    }

    public function lock(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['lock', 'unlock'])],
        ]);

        try {
            $reply = $data['action'] === 'lock'
                ? $client->lockDomain($domain->name)
                : $client->unlockDomain($domain->name);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'The domain lock was not changed. '.$exception->getMessage());
        }

        Activity::log('domain.lock', 'Domain '.$domain->name.' is '.($data['action'] === 'lock' ? 'locked' : 'unlocked').'.', [
            'domain_id' => $domain->id,
        ]);

        $already = in_array((string) ($reply['code'] ?? ''), ['252', '253'], true);
        $message = $data['action'] === 'lock' ? 'The domain is locked at NameSilo.' : 'The domain is unlocked at NameSilo.';

        if ($already) {
            $message = (string) ($reply['detail'] ?? 'The domain was already in that state.');
        }

        return back()->with('status', $message);
    }

    public function privacy(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'remove'])],
        ]);

        try {
            if ($data['action'] === 'add') {
                $client->addPrivacy($domain->name);
            } else {
                $client->removePrivacy($domain->name);
            }
        } catch (IntegrationException $exception) {
            return back()->with('error', 'WHOIS privacy was not changed. '.$exception->getMessage());
        }

        Activity::log('domain.privacy', 'WHOIS privacy '.($data['action'] === 'add' ? 'turned on' : 'turned off').' for '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', $data['action'] === 'add'
            ? 'WHOIS privacy is on for '.$domain->name.'.'
            : 'WHOIS privacy is off for '.$domain->name.'.');
    }

    public function autoRenew(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        $data = $request->validate([
            'action' => ['required', Rule::in(['on', 'off'])],
        ]);

        try {
            $reply = $data['action'] === 'on'
                ? $client->addAutoRenewal($domain->name)
                : $client->removeAutoRenewal($domain->name);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Auto-renew was not changed. '.$exception->getMessage());
        }

        Activity::log('domain.auto_renew', 'Auto-renew at NameSilo turned '.$data['action'].' for '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        $already = in_array((string) ($reply['code'] ?? ''), ['250', '251'], true);
        $message = $data['action'] === 'on'
            ? 'Auto-renew is on at NameSilo for '.$domain->name.'. NameSilo charges your NameSilo account when the domain expires.'
            : 'Auto-renew is off at NameSilo for '.$domain->name.'.';

        if ($already) {
            $message = (string) ($reply['detail'] ?? 'Auto-renew was already in that state.');
        }

        return back()->with('status', $message);
    }

    public function authCode(Request $request, Domain $domain, NameSiloClient $client): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        try {
            $client->retrieveAuthCode($domain->name);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'The transfer code was not sent. '.$exception->getMessage());
        }

        Activity::log('domain.auth_code', 'Transfer code email requested for '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'NameSilo sent the transfer code of '.$domain->name.' to the registrant contact email. Unlock the domain first before another registrar can start the transfer.');
    }

    public function sync(Request $request, Domain $domain, NameSiloClient $client, DomainSync $sync): RedirectResponse
    {
        $this->authorizeDomain($request, $domain);

        if (($error = $this->guardManaged($domain, $client)) !== null) {
            return back()->with('error', $error);
        }

        try {
            $sync->refresh($domain);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Domain was not refreshed. '.$exception->getMessage());
        }

        return back()->with('status', $domain->name.' is refreshed from NameSilo.');
    }

    private function authorizeDomain(Request $request, Domain $domain): void
    {
        $user = $request->user();

        abort_unless($user !== null && ($user->id === $domain->user_id || $user->isAdmin()), 403);
    }

    private function guardManaged(Domain $domain, NameSiloClient $client): ?string
    {
        if (! $client->configured()) {
            return 'NameSilo is not connected. Add the API key in Admin → Integrations.';
        }

        if ($domain->registrar !== 'namesilo') {
            return 'This domain is not registered at NameSilo, so it cannot be managed here.';
        }

        if ($domain->status !== 'active') {
            return 'Only active domains can be managed here.';
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $details
     * @return array{locked: ?bool, private: ?bool, auto_renew: ?bool, expires: string, status: string, forward_url: string, verification: string, nameservers: list<string>}
     */
    private function registrarFlags(?array $details): array
    {
        $yes = static fn (mixed $value): ?bool => $value === null || $value === ''
            ? null
            : in_array(strtolower((string) $value), ['yes', '1', 'true', 'on', 'active'], true);

        return [
            'locked' => $yes($details['locked'] ?? null),
            'private' => $yes($details['private'] ?? null),
            'auto_renew' => $yes($details['auto_renew'] ?? null),
            'expires' => (string) ($details['expires'] ?? ''),
            'status' => (string) ($details['status'] ?? ''),
            'forward_url' => (string) ($details['forward_url'] ?? ''),
            'verification' => (string) ($details['email_verification_required'] ?? ''),
            'nameservers' => $this->nameserverList($details ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $details
     * @return list<string>
     */
    private function nameserverList(array $details): array
    {
        $rows = $details['nameservers'] ?? [];
        $nameservers = [];

        if (! is_array($rows)) {
            return [];
        }

        if (isset($rows['nameserver'])) {
            $rows = [$rows];
        }

        foreach ($rows as $row) {
            if (is_array($row) && isset($row['nameserver']) && trim((string) $row['nameserver']) !== '') {
                $nameservers[] = strtolower(trim((string) $row['nameserver']));
            } elseif (is_string($row) && trim($row) !== '') {
                $nameservers[] = strtolower(trim($row));
            }
        }

        return $nameservers;
    }

    private function relativeHost(Domain $domain, string $host): string
    {
        $host = strtolower(rtrim(trim($host), '.'));
        $name = strtolower($domain->name);

        if ($host === '' || $host === '@' || $host === $name) {
            return '';
        }

        $suffix = '.'.$name;

        if (str_ends_with($host, $suffix)) {
            return substr($host, 0, -strlen($suffix));
        }

        return $host;
    }

    private function hostForApi(Domain $domain, string $host): string
    {
        $relative = $this->relativeHost($domain, $host);

        return $relative === '' ? strtolower($domain->name) : $relative;
    }
}
