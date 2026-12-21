<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use App\Services\Audit;
use App\Services\DnsZones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use RuntimeException;

class DnsZoneController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $zones = DnsZone::with('records')
            ->when($search !== '', fn ($query) => $query->where('domain', 'like', '%'.$search.'%'))
            ->orderBy('domain')
            ->get();

        return view('admin.dns.index', [
            'zones' => $zones,
            'types' => DnsZones::TYPES,
            'serverIp' => $this->serverIp($request),
            'search' => $search,
        ]);
    }

    public function store(Request $request, DnsZones $dns): RedirectResponse
    {
        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:'.DnsZone::DOMAIN_REGEX],
        ]);

        $domain = strtolower(trim($data['domain']));

        if (DnsZone::where('domain', $domain)->exists()) {
            return back()->withInput()->with('error', 'The zone '.$domain.' already exists.');
        }

        try {
            $zone = $dns->create($domain, $this->serverIp($request));
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->withInput()->with('error', 'The zone could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.zone.create', 'Created the DNS zone '.$zone->domain);

        return redirect()->route('admin.dns.index')
            ->with('status', 'The zone '.$domain.' is ready with '.count($zone->nameservers()).' nameservers.');
    }

    public function destroy(DnsZone $zone, DnsZones $dns): RedirectResponse
    {
        // A live site or parked name reads its name from this zone. Remove that first.
        if (Website::where('domain', $zone->domain)->exists()
            || User::where('domain', $zone->domain)->exists()
            || ParkedDomain::where('domain', $zone->domain)->exists()) {
            return back()->with('error', 'The zone '.$zone->domain.' belongs to a live website, parked domain or account. Remove that first.');
        }

        try {
            $dns->destroy($zone);
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The zone could not be removed: '.$exception->getMessage());
        }

        Audit::log('dns.zone.delete', 'Deleted the DNS zone '.$zone->domain);

        return redirect()->route('admin.dns.index')->with('status', 'The zone '.$zone->domain.' is removed.');
    }

    public function recordStore(Request $request, DnsZone $zone, DnsZones $dns): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:253', 'regex:'.DnsZones::NAME_REGEX],
            'type' => ['required', 'string', 'in:'.implode(',', DnsZones::TYPES)],
            'content' => ['required', 'string', 'max:255'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $name = strtolower(trim($data['name']));
        $type = $data['type'];
        $content = DnsZones::content($type, trim($data['content']));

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
            'ttl' => $data['ttl'] ?? 3600,
            'priority' => in_array($type, ['MX', 'SRV'], true) ? ($data['priority'] ?? 10) : null,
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

        return redirect()->route('admin.dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is added to '.$zone->domain.'.'.($warning ? ' '.$warning : ''));
    }

    public function recordUpdate(Request $request, DnsZone $zone, DnsRecord $record, DnsZones $dns): RedirectResponse
    {
        abort_unless($record->dns_zone_id === $zone->id, 404);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:253', 'regex:'.DnsZones::NAME_REGEX],
            'type' => ['required', 'string', 'in:'.implode(',', DnsZones::TYPES)],
            'content' => ['required', 'string', 'max:255'],
            'ttl' => ['nullable', 'integer', 'min:60', 'max:86400'],
            'priority' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        $name = strtolower(trim($data['name']));
        $type = $data['type'];
        $content = DnsZones::content($type, trim($data['content']));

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
            'ttl' => $data['ttl'] ?? 3600,
            'priority' => in_array($type, ['MX', 'SRV'], true) ? ($data['priority'] ?? 10) : null,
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

        return redirect()->route('admin.dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is updated in '.$zone->domain.'.'.($warning ? ' '.$warning : ''));
    }

    public function recordDestroy(DnsZone $zone, DnsRecord $record, DnsZones $dns): RedirectResponse
    {
        abort_unless($record->dns_zone_id === $zone->id, 404);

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

        return redirect()->route('admin.dns.index')->with('status', 'The record is removed.');
    }

    /**
     * Download the zone as a text file.
     */
    public function export(DnsZone $zone, DnsZones $dns)
    {
        return response($dns->render($zone), 200, [
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="'.$zone->domain.'.zone.txt"',
        ]);
    }

    /**
     * Add records from pasted zone text or an uploaded zone file.
     */
    public function import(Request $request, DnsZone $zone, DnsZones $dns): RedirectResponse
    {
        $data = $request->validate([
            'text' => ['nullable', 'string', 'max:200000'],
            'file' => ['nullable', 'file', 'max:1024'],
        ]);

        $text = (string) ($data['text'] ?? '');

        if ($request->hasFile('file')) {
            $text = (string) file_get_contents($request->file('file')->getRealPath());
        }

        if (trim($text) === '') {
            return back()->with('error', 'Paste zone text or choose a file to import.');
        }

        $dns->zoneForImport = $zone->domain;
        $parsed = $dns->parseImport($text);
        $added = 0;
        $created = [];

        foreach ($parsed['records'] as $record) {
            $exists = $zone->records()
                ->where('name', $record['name'])
                ->where('type', $record['type'])
                ->where('content', $record['content'])
                ->exists();

            if ($exists) {
                continue;
            }

            $row = $zone->records()->create($record);
            $created[] = $row->id;
            $added++;
        }

        if ($added > 0) {
            try {
                $dns->sync($zone);
            } catch (RuntimeException $exception) {
                report($exception);
                DnsRecord::whereIn('id', $created)->delete();

                return back()->with('error', 'The records were not saved. BIND refused the zone: '.$exception->getMessage());
            }
        }

        Audit::log('dns.zone.import', 'Imported '.$added.' record(s) into the zone '.$zone->domain);

        $note = $added.' record(s) are added.';

        if ($parsed['errors'] !== []) {
            $note .= ' Lines with a problem: '.implode(', ', array_slice($parsed['errors'], 0, 8)).'.';
        }

        return redirect()->route('admin.dns.index')->with('status', $note);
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
