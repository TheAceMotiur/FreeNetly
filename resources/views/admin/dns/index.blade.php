@extends('layouts.whm')

@section('title', 'DNS zones')

@section('content')
    @php($editing = (int) request('edit'))

    <div class="panel">
        <h2>Add a DNS zone</h2>
        <p class="muted" style="font-size:14px;margin:0 0 14px">
            BIND answers for these zones on port 53. The default records point the domain and
            <code>www</code> to <code>{{ $serverIp }}</code>. Set the nameservers at the domain
            registrar to the two nameservers below.
        </p>
        <form method="POST" action="{{ route('admin.dns.store') }}">
            @csrf
            <div class="field">
                <label>
                    Domain name
                    <input type="text" name="domain" value="{{ old('domain') }}" placeholder="example.com" required>
                </label>
                <button type="submit" class="btn">Add zone</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Zones ({{ $zones->count() }})</h2>

        @forelse ($zones as $zone)
            <div style="padding:16px 0;border-top:1px solid rgba(255,255,255,.06)">
                <div class="row-actions" style="justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
                    <div>
                        <strong style="font-size:16px">{{ $zone->domain }}</strong>
                        <div class="muted" style="font-size:13px;margin-top:4px">
                            Nameservers: {{ implode(' and ', $zone->nameservers()) }} ·
                            Serial {{ $zone->serial }} ·
                            Updated {{ $zone->updated_at?->format('Y-m-d H:i') }}
                        </div>
                    </div>
                    <form method="POST" action="{{ route('admin.dns.destroy', $zone) }}" class="inline"
                          onsubmit="return confirm('Delete the zone {{ $zone->domain }}? All its records and the BIND entry are removed.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn danger small">Delete zone</button>
                    </form>
                </div>

                <table style="margin-top:12px">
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
                        @if ($editing === $record->id)
                            <tr>
                                <td colspan="5">
                                    <form method="POST" action="{{ route('admin.dns.records.update', [$zone, $record]) }}">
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
                                                <input type="number" name="priority" value="{{ old('priority', $record->priority) }}" min="0" max="65535" placeholder="MX" style="width:80px">
                                            </label>
                                            <label>
                                                Value
                                                <input type="text" name="content" value="{{ old('content', $record->content) }}" required>
                                            </label>
                                            <button type="submit" class="btn small">Save record</button>
                                            <a class="btn ghost small" href="{{ route('admin.dns.index') }}">Cancel</a>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @else
                            <tr>
                                <td>{{ $record->name }}</td>
                                <td><span class="badge ok">{{ $record->type }}</span></td>
                                <td class="muted">{{ $record->ttl }}</td>
                                <td style="word-break:break-all">
                                    @if ($record->type === 'MX')
                                        {{ $record->priority }} {{ $record->content }}
                                    @else
                                        {{ $record->content }}
                                    @endif
                                </td>
                                <td style="text-align:right">
                                    <div class="row-actions">
                                        <a class="btn ghost small" href="{{ route('admin.dns.index', ['edit' => $record->id]) }}">Edit</a>
                                        <form method="POST"
                                              action="{{ route('admin.dns.records.destroy', [$zone, $record]) }}"
                                              class="inline"
                                              onsubmit="return confirm('Remove this {{ $record->type }} record?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn danger small">Remove</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endif
                    @endforeach
                    </tbody>
                </table>

                <form method="POST" action="{{ route('admin.dns.records.store', $zone) }}" style="margin-top:14px">
                    @csrf
                    <div class="field">
                        <label>
                            Name
                            <input type="text" name="name" value="@" size="10" required>
                        </label>
                        <label>
                            Type
                            <select name="type">
                                @foreach ($types as $type)
                                    <option value="{{ $type }}">{{ $type }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label>
                            TTL
                            <input type="number" name="ttl" value="3600" min="60" max="86400" style="width:90px">
                        </label>
                        <label>
                            Priority
                            <input type="number" name="priority" min="0" max="65535" placeholder="MX" style="width:80px">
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
                No zones yet. Add a domain above. BIND must run for the panel to publish a zone.
            </p>
        @endforelse
    </div>

    <div class="panel">
        <h2>How it works</h2>
        <p class="muted" style="font-size:14px;margin:0">
            Every change writes the whole zone again. BIND checks it with
            <code>named-checkzone</code> before the panel puts it in place. A zone that fails the
            check is not saved. Zone files live in <code>/etc/bind/freenetly/zones</code>.
            Zone transfers are off. The panel does not sign zones with DNSSEC.
        </p>
    </div>
@endsection
