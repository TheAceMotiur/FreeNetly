<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Models\ParkedDomain;
use App\Models\Website;
use App\Services\Audit;
use App\Services\DnsZones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

/**
 * DNS records for the domains of one account. The admin manages the whole
 * server; an account manages only the zones of its own websites and parked
 * domains. Nameserver records stay with the admin.
 */
class UserDnsController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        $siteDomains = Website::where('user_id', $user->id)->orderBy('domain')->pluck('domain');
        $parkedDomains = ParkedDomain::where('user_id', $user->id)->orderBy('domain')->pluck('domain');
        $ownedDomains = $siteDomains
            ->merge($parkedDomains)
            ->unique()
            ->values();

        $zones = DnsZone::with('records')
            ->whereIn('domain', $ownedDomains)
            ->orderBy('domain')
            ->get();

        return view('dns.index', [
            'zones' => $zones,
            'missingZones' => $ownedDomains->diff($zones->pluck('domain'))->values(),
            'types' => DnsZones::CUSTOMER_TYPES,
        ]);
    }

    public function store(Request $request, DnsZones $dns): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:'.DnsZone::DOMAIN_REGEX],
        ]);

        $domain = strtolower(trim($data['domain']));
        $user = $request->user();

        $ownsSite = Website::where('user_id', $user->id)->where('domain', $domain)->exists();
        $ownsParked = ParkedDomain::where('user_id', $user->id)->where('domain', $domain)->exists();

        abort_unless($ownsSite || $ownsParked, 404);

        if (DnsZone::where('domain', $domain)->exists()) {
            return back()->with('error', 'The zone '.$domain.' already exists.');
        }

        try {
            $zone = $dns->create($domain, $this->serverIp($request));
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The zone could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.zone.create', 'Created the DNS zone '.$zone->domain);

        return redirect()->route('dns.index')
            ->with('status', 'The zone '.$domain.' is ready with '.count($zone->nameservers()).' nameservers.');
    }

    public function recordStore(Request $request, DnsZone $zone, DnsZones $dns): RedirectResponse
    {
        $this->authorizeZone($request, $zone);

        $data = $this->recordData($request);
        $name = $data['name'];
        $type = $data['type'];
        $content = $data['content'];

        if (! DnsZones::customerMaySet($type, $name)) {
            return back()->withInput()->with('error', 'This record is managed by the server admin.');
        }

        if ($conflict = DnsZones::conflict($zone->records()->get(), $type, $name)) {
            return back()->withInput()->with('error', $conflict);
        }

        if ($zone->records()->where('name', $name)->where('type', $type)->where('content', $content)->exists()) {
            return back()->with('error', 'That record already exists.');
        }

        $record = $zone->records()->create([
            'name' => $name,
            'type' => $type,
            'content' => $content,
            'ttl' => $data['ttl'],
            'priority' => $data['priority'],
        ]);

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $record->delete();

            return back()->withInput()->with('error', 'The record could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.record.create', 'Added '.$type.' '.$name.' to the zone '.$zone->domain);

        $warning = DnsZones::addressWarning($zone->records()->get(), $type, $name, $content);

        return redirect()->route('dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is added to '.$zone->domain.'.'.($warning ? ' '.$warning : ''));
    }

    public function recordUpdate(Request $request, DnsZone $zone, DnsRecord $record, DnsZones $dns): RedirectResponse
    {
        $this->authorizeZone($request, $zone);
        abort_unless($record->dns_zone_id === $zone->id, 404);

        if (! DnsZones::customerMayChange($record)) {
            return back()->with('error', 'This record is managed by the server admin.');
        }

        $data = $this->recordData($request);
        $name = $data['name'];
        $type = $data['type'];
        $content = $data['content'];

        if (! DnsZones::customerMaySet($type, $name)) {
            return back()->withInput()->with('error', 'This record is managed by the server admin.');
        }

        if ($conflict = DnsZones::conflict($zone->records()->get(), $type, $name, $record->id)) {
            return back()->withInput()->with('error', $conflict);
        }

        $duplicate = $zone->records()
            ->where('id', '!=', $record->id)
            ->where('name', $name)
            ->where('type', $type)
            ->where('content', $content)
            ->exists();

        if ($duplicate) {
            return back()->with('error', 'That record already exists.');
        }

        $before = $record->only(['name', 'type', 'content', 'ttl', 'priority']);

        $record->update([
            'name' => $name,
            'type' => $type,
            'content' => $content,
            'ttl' => $data['ttl'],
            'priority' => $data['priority'],
        ]);

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $record->update($before);

            return back()->with('error', 'The record could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.record.update', 'Changed '.$type.' '.$name.' in the zone '.$zone->domain);

        $warning = DnsZones::addressWarning($zone->records()->get(), $type, $name, $content, $record->id);

        return redirect()->route('dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is updated in '.$zone->domain.'.'.($warning ? ' '.$warning : ''));
    }

    public function recordDestroy(Request $request, DnsZone $zone, DnsRecord $record, DnsZones $dns): RedirectResponse
    {
        $this->authorizeZone($request, $zone);
        abort_unless($record->dns_zone_id === $zone->id, 404);

        if (! DnsZones::customerMayChange($record)) {
            return back()->with('error', 'This record is managed by the server admin.');
        }

        $data = $record->only(['name', 'type', 'content', 'ttl', 'priority']);
        $record->delete();

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $zone->records()->create($data);

            return back()->with('error', 'The record could not be removed: '.$exception->getMessage());
        }

        Audit::log('dns.record.delete', 'Removed '.$data['type'].' '.$data['name'].' from the zone '.$zone->domain);

        return redirect()->route('dns.index')->with('status', 'The record is removed.');
    }

    /**
     * Validate a record form and return the values to save.
     *
     * @return array{name: string, type: string, content: string, ttl: int, priority: ?int}
     */
    private function recordData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:253', 'regex:'.DnsZones::NAME_REGEX],
            'type' => ['required', 'string', 'in:'.implode(',', DnsZones::CUSTOMER_TYPES)],
            'content' => ['required', 'string', 'max:255'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $type = $data['type'];

        return [
            'name' => strtolower(trim($data['name'])),
            'type' => $type,
            'content' => DnsZones::content($type, trim($data['content'])),
            'ttl' => (int) ($data['ttl'] ?? 3600),
            'priority' => in_array($type, ['MX', 'SRV'], true) ? (int) ($data['priority'] ?? 10) : null,
        ];
    }

    private function authorizeZone(Request $request, DnsZone $zone): void
    {
        abort_unless($zone->isOwnedBy($request->user()), 404);
    }

    private function serverIp(Request $request): string
    {
        $ip = (string) config('panel.dns_ip');

        if ($ip === '') {
            $ip = (string) ($request->server('SERVER_ADDR') ?: '127.0.0.1');
        }

        return $ip;
    }
}
