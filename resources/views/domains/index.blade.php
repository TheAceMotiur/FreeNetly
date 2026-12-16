@extends('layouts.app')

@section('title', 'Manage Domains')

@section('content')
    <div class="panel">
        <h2>Domain tools</h2>
        <div class="row-actions">
            <a class="btn small" href="{{ route('domains.add') }}">Add Domain</a>
            <a class="btn ghost small" href="{{ route('domains.addon') }}">Add Addon Domain</a>
            <a class="btn ghost small" href="{{ route('subdomains.index') }}">Subdomains</a>
            <a class="btn ghost small" href="{{ route('aliases.index') }}">Aliases</a>
            <a class="btn ghost small" href="{{ route('redirects.index') }}">Redirects</a>
            <a class="btn ghost small" href="{{ route('dns.index') }}">DNS Zone Settings</a>
            <a class="btn ghost small" href="{{ route('network-tools.index') }}">Network Tools</a>
            <a class="btn ghost small" href="{{ route('dnssec.index') }}">Manage DNSSEC</a>
        </div>
    </div>

    <div class="panel">
        <h2>Domains ({{ $websites->count() + $parked->count() + $subdomains->count() }})</h2>
        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>Type</th>
                <th>Points to</th>
                <th>DNS zone</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($websites as $website)
                <tr>
                    <td data-label="Domain">
                        <strong>{{ $website->domain }}</strong>
                        @if ($website->https)
                            <span class="badge ok">HTTPS</span>
                        @endif
                    </td>
                    <td data-label="Type">{{ $user->isAdmin() ? 'Website' : ($website->domain === $user->domain ? 'Main domain' : 'Addon domain') }}</td>
                    <td class="muted" data-label="Points to"><code>{{ $website->document_root }}</code></td>
                    <td data-label="DNS zone">
                        @if ($zoneNames->contains($website->domain))
                            <span class="badge ok">ready</span>
                        @else
                            <span class="badge off">missing</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <a class="btn ghost small" href="{{ route('websites.index') }}">Manage website</a>
                    </td>
                </tr>
            @endforeach

            @foreach ($parked as $item)
                <tr>
                    <td data-label="Domain"><strong>{{ $item->domain }}</strong></td>
                    <td data-label="Type">Alias</td>
                    <td class="muted" data-label="Points to">Shows {{ $item->website?->domain }}</td>
                    <td data-label="DNS zone">
                        @if ($zoneNames->contains($item->domain))
                            <span class="badge ok">ready</span>
                        @else
                            <span class="badge off">missing</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <a class="btn ghost small" href="{{ route('aliases.index') }}">Manage alias</a>
                    </td>
                </tr>
            @endforeach

            @foreach ($subdomains as $item)
                <tr>
                    <td data-label="Domain"><strong>{{ $item->domain }}</strong></td>
                    <td data-label="Type">Subdomain</td>
                    <td class="muted" data-label="Points to"><code>{{ $item->documentRoot() }}</code></td>
                    <td data-label="DNS zone">
                        @if ($zoneNames->contains($item->website?->domain))
                            <span class="badge ok">in parent zone</span>
                        @else
                            <span class="badge off">missing</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <a class="btn ghost small" href="{{ route('subdomains.index') }}">Manage subdomain</a>
                    </td>
                </tr>
            @endforeach

            @if ($websites->isEmpty() && $parked->isEmpty() && $subdomains->isEmpty())
                <tr>
                    <td colspan="5" class="muted">No domain yet. Use Add Domain to create the first website.</td>
                </tr>
            @endif
            </tbody>
        </table>
    </div>

    <p><a class="btn ghost small" href="{{ route('websites.index') }}">Websites and HTTPS</a></p>
@endsection
