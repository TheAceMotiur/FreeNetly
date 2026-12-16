@extends('layouts.app')

@section('title', 'DNS Zone Settings')

@section('content')
    @php($editing = (int) request('edit'))

    @if ($missingZones->isNotEmpty())
        <div class="panel">
            <h2>Domains without a DNS zone</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Create the zone for a domain so this server can answer for it. Point the domain's
                nameserver records at this server, or set the zone nameservers at your registrar.
            </p>
            @foreach ($missingZones as $domain)
                <form method="POST" action="{{ route('dns.store') }}" class="inline" style="margin-right:8px">
                    @csrf
                    <input type="hidden" name="domain" value="{{ $domain }}">
                    <button type="submit" class="btn small">Create zone for {{ $domain }}</button>
                </form>
            @endforeach
        </div>
    @endif

    <div class="panel">
        <h2>Your DNS zones ({{ $zones->count() }})</h2>

        @forelse ($zones as $zone)
            <div style="padding:16px 0;border-top:1px solid rgba(255,255,255,.06)">
                <div>
                    <strong style="font-size:16px">{{ $zone->domain }}</strong>
                    <div class="muted" style="font-size:13px;margin-top:4px">
                        Nameservers: {{ implode(' and ', $zone->nameservers()) }} ·
                        Serial {{ $zone->serial }} ·
                        Updated {{ $zone->updated_at?->format('Y-m-d H:i') }}
                    </div>
                </div>

                <table class="dns-table" style="margin-top:12px">
                    <thead>
                    <tr>
                        <th>Name</th>
                        <th>Type</th>
                        <th>TTL</th>
                        <th>Value</th>
                        <th></th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($zone->records as $record)
                        @php($editable = \App\Services\DnsZones::customerMayChange($record))

                        @if ($editable && $editing === $record->id)
                            <tr>
                                <td colspan="5">
                                    <form method="POST" action="{{ route('dns.records.update', [$zone, $record]) }}">
                                        @csrf
                                        @method('PUT')
                                        <div class="field">
                                            <label>
                                                Name
                                                <input type="text" name="name" value="{{ old('name', $record->name) }}" size="10" required>
                                            </label>
                                            <label>
                                                Type
                                                <select name="type">
                                                    @foreach ($types as $type)
                                                        <option value="{{ $type }}" @selected(old('type', $record->type) === $type)>{{ $type }}</option>
                                                    @endforeach
                                                </select>
                                            </label>
                                            <label>
                                                TTL
                                                <input type="number" name="ttl" value="{{ old('ttl', $record->ttl) }}" min="60" max="86400" style="width:90px">
                                            </label>
                                            <label>
                                                Priority
                                                <input type="number" name="priority" value="{{ old('priority', $record->priority) }}" min="0" max="65535" placeholder="MX/SRV" style="width:80px">
                                            </label>
                                            <label>
                                                Value
                                                <input type="text" name="content" value="{{ old('content', $record->content) }}" required>
                                            </label>
                                            <button type="submit" class="btn small">Save record</button>
                                            <a class="btn ghost small" href="{{ route('dns.index') }}">Cancel</a>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @else
                            <tr>
                                <td data-label="Name">{{ $record->name }}</td>
                                <td data-label="Type"><span class="badge ok">{{ $record->type }}</span></td>
                                <td class="muted" data-label="TTL">{{ $record->ttl }}</td>
                                <td style="word-break:break-all" data-label="Value">
                                    @if (in_array($record->type, ['MX', 'SRV'], true))
                                        {{ $record->priority }} {{ $record->content }}
                                    @else
                                        {{ $record->content }}
                                    @endif
                                </td>
                                <td class="dns-actions" style="text-align:right">
                                    @if ($editable)
                                        <div class="row-actions">
                                            <a class="btn ghost small" href="{{ route('dns.index', ['edit' => $record->id]) }}">Edit</a>
                                            <form method="POST"
                                                  action="{{ route('dns.records.destroy', [$zone, $record]) }}"
                                                  class="inline"
                                                  onsubmit="return confirm('Remove this {{ $record->type }} record?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn danger small">Remove</button>
                                            </form>
                                        </div>
                                    @else
                                        <span class="muted" style="font-size:12px">managed by the admin</span>
                                    @endif
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>

                <form method="POST" action="{{ route('dns.records.store', $zone) }}" style="margin-top:14px">
                    @csrf
                    <div class="field">
                        <label>
                            Name
                            <input type="text" name="name" value="{{ old('name', '@') }}" size="10" required>
                        </label>
                        <label>
                            Type
                            <select name="type">
                                @foreach ($types as $type)
                                    <option value="{{ $type }}" @selected(old('type') === $type)>{{ $type }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            TTL
                            <input type="number" name="ttl" value="{{ old('ttl', 3600) }}" min="60" max="86400" style="width:90px">
                        </label>
                        <label>
                            Priority
                            <input type="number" name="priority" value="{{ old('priority') }}" min="0" max="65535" placeholder="MX/SRV" style="width:80px">
                        </label>
                        <label>
                            Value
                            <input type="text" name="content" value="{{ old('content') }}" placeholder="203.0.113.10" required>
                        </label>
                        <button type="submit" class="btn small">Add record</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">
                No DNS zones yet. A zone is made with each website. If a domain has no zone,
                use the button above to create it.
            </p>
        @endforelse
    </div>

    <div class="panel">
        <h2>How it works</h2>
        <p class="muted" style="font-size:14px;margin:0">
            Every change writes the whole zone again. BIND checks it with
            <code>named-checkzone</code> before the panel puts it in place. A zone that fails the
            check is not saved. Changes to the values used for mail delivery can take a few
            minutes to reach other DNS servers. Nameserver records and the ns1 and ns2 address
            records are managed by the admin.
        </p>
    </div>
@endsection
