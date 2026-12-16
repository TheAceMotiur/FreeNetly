@extends('layouts.app')

@section('title', 'Manage DNSSEC')

@section('content')
    <div class="panel">
        <h2>DNSSEC</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            DNSSEC signs the DNS answers of a zone. Turn it on here, then add the DS record at your
            registrar. Remove the DS record at the registrar before you turn DNSSEC off.
            A change at the registrar can take some hours to reach other DNS servers.
        </p>

        @if ($missingZones->isNotEmpty())
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                These domains have no DNS zone on this server yet:
                {{ $missingZones->implode(', ') }}.
                <a href="{{ route('dns.index') }}">Create the zone on the DNS Zone Settings page</a> first.
            </p>
        @endif

        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>Status</th>
                <th>DS record for the registrar</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($zones as $zone)
                <tr>
                    <td data-label="Domain">
                        <strong>{{ $zone->domain }}</strong>
                        @if ($zone->dnssec_checked_at)
                            <div class="muted" style="font-size:12px">Checked {{ $zone->dnssec_checked_at->format('Y-m-d H:i') }}</div>
                        @endif
                    </td>
                    <td data-label="Status">
                        @if ($zone->dnssec_enabled)
                            <span class="badge ok">on</span>
                        @else
                            <span class="badge off">off</span>
                        @endif
                    </td>
                    <td data-label="DS record">
                        @if ($zone->dnssec_ds)
                            <code style="white-space:pre-wrap;word-break:break-all;font-size:12px">{{ $zone->dnssec_ds }}</code>
                        @elseif ($zone->dnssec_enabled)
                            <span class="muted" style="font-size:12px">Not ready yet. Use Refresh DS record.</span>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <div class="row-actions">
                            @if ($zone->dnssec_enabled)
                                <form method="POST" action="{{ route('dnssec.refresh', $zone) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Refresh DS record</button>
                                </form>
                                <form method="POST" action="{{ route('dnssec.disable', $zone) }}" class="inline"
                                      onsubmit="return confirm('Turn off DNSSEC for {{ $zone->domain }}? Remove the DS record at your registrar first.');">
                                    @csrf
                                    <button type="submit" class="btn danger small">Turn off</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('dnssec.enable', $zone) }}" class="inline"
                                      onsubmit="return confirm('Turn on DNSSEC for {{ $zone->domain }}?');">
                                    @csrf
                                    <button type="submit" class="btn small">Turn on</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No DNS zone to sign yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p><a class="btn ghost small" href="{{ route('domains.index') }}">Back to Manage Domains</a></p>
@endsection
