<?php

namespace App\Http\Controllers;

use App\Models\DnsRecord;
use App\Models\DnsZone;
use App\Services\Audit;
use App\Services\DnsZones;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class DnsZoneController extends Controller
{
    public function index(): View
    {
        return view('admin.dns.index', [
            'zones' => DnsZone::with('records')->orderBy('domain')->get(),
            'types' => DnsZones::TYPES,
            'serverIp' => $this->serverIp(request()),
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
            DnsZone::where('domain', $domain)->delete();

            return back()->withInput()->with('error', 'The zone could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.zone.create', 'Created the DNS zone '.$zone->domain);

        return redirect()->route('admin.dns.index')
            ->with('status', 'The zone '.$domain.' is ready with '.count($zone->nameservers()).' nameservers.');
    }

    public function destroy(DnsZone $zone, DnsZones $dns): RedirectResponse
    {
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
        $content = $this->checkedContent($type, trim($data['content']));

        if ($zone->records()->where('name', $name)->where('type', $type)->where('content', $content)->exists()) {
            return back()->with('error', 'That record already exists.');
        }

        $record = $zone->records()->create([
            'name' => $name,
            'type' => $type,
            'content' => $content,
            'ttl' => $data['ttl'] ?? 3600,
            'priority' => $type === 'MX' ? ($data['priority'] ?? 10) : null,
        ]);

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $record->delete();

            return back()->withInput()->with('error', 'The record could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.record.create', 'Added '.$type.' '.$name.' to the zone '.$zone->domain);

        return redirect()->route('admin.dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is added to '.$zone->domain.'.');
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
        $content = $this->checkedContent($type, trim($data['content']));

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
            'priority' => $type === 'MX' ? ($data['priority'] ?? 10) : null,
        ]);

        try {
            $dns->sync($zone);
        } catch (RuntimeException $exception) {
            report($exception);
            $record->update($before);

            return back()->with('error', 'The record could not be saved: '.$exception->getMessage());
        }

        Audit::log('dns.record.update', 'Changed '.$type.' '.$name.' in the zone '.$zone->domain);

        return redirect()->route('admin.dns.index')
            ->with('status', 'The record '.$name.' '.$type.' is updated in '.$zone->domain.'.');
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
     * @throws ValidationException
     */
    private function checkedContent(string $type, string $content): string
    {
        $valid = match ($type) {
            'A' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false,
            'AAAA' => filter_var($content, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false,
            'CNAME', 'MX', 'NS' => preg_match(DnsZone::DOMAIN_REGEX, strtolower($content)) === 1,
            'TXT' => preg_match('/[^\x20-\x7E]/', $content) === 0,
            default => false,
        };

        $expected = match ($type) {
            'A' => 'an IPv4 address, for example 203.0.113.10',
            'AAAA' => 'an IPv6 address',
            'CNAME', 'MX', 'NS' => 'a host name, for example mail.example.com',
            'TXT' => 'printable text of up to 255 characters',
            default => 'a value',
        };

        if (! $valid || ($type === 'TXT' && $content === '')) {
            throw ValidationException::withMessages([
                'content' => 'The content of a '.$type.' record must be '.$expected.'.',
            ]);
        }

        return $content;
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
