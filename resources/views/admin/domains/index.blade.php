@extends('layouts.admin')

@section('title', 'Domains')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Domains.</h1>
        <p>Registered and reserved domain names. Release a domain to make the name available again.</p>
    </div>
    <div class="actions">
        <a href="{{ route('admin.domain-pricing.index') }}" class="btn btn-outline btn-sm">Domain pricing</a>
        <a href="{{ route('admin.transfers.index') }}" class="btn btn-outline btn-sm">Domain transfers</a>
        <a href="{{ route('admin.domains.export', array_filter(['q' => $q])) }}" class="btn btn-outline btn-sm">Export CSV</a>
        <button type="button" class="btn btn-outline btn-sm" data-export-selected data-base="{{ route('admin.domains.export', array_filter(['q' => $q])) }}">Export selected</button>
        <form method="POST" action="{{ route('admin.domains.sync') }}" onsubmit="return confirm('Sync domain expiry dates and states from NameSilo now?');">
            @csrf
            <button type="submit" class="btn btn-light btn-sm">Sync with registrar</button>
        </form>
    </div>
</div>

<form method="GET" action="{{ route('admin.domains.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Domain, owner name or email" aria-label="Search domains" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.domains.index') }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

@if ($domains->isNotEmpty())
    <form method="POST" action="{{ route('admin.domains.bulk') }}" id="bulk-form" class="actions" style="margin-bottom: 16px;" onsubmit="return confirm('Release all ticked domains? They become available to other customers.');">
        @csrf
        <button type="submit" class="btn btn-danger btn-sm">Release ticked domains</button>
    </form>
@endif

@if ($domains->isEmpty())
    <div class="card empty">No domains have been ordered yet.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th><input type="checkbox" data-select-all aria-label="Select all domains"></th>
                    <th>Domain</th>
                    <th>Owner</th>
                    <th>Status</th>
                    <th>Registered</th>
                    <th>Expires</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($domains as $domain)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $domain->id }}" form="bulk-form" aria-label="Select {{ $domain->name }}"></td>
                        <td class="num" style="font-size: 14px;">{{ $domain->name }}</td>
                        <td>
                            <div class="cell-title">{{ $domain->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $domain->user->email ?? '' }}</div>
                        </td>
                        <td>
                            @if ($domain->status === 'active')
                                <span class="badge badge-active">Active</span>
                            @elseif ($domain->status === 'transferring')
                                <span class="badge badge-pending">Transferring</span>
                            @elseif ($domain->status === 'transferred')
                                <span class="badge badge-cancelled">Transferred out</span>
                            @else
                                <span class="badge badge-pending">Pending</span>
                            @endif
                            @if ($domain->transfer_status)
                                <div class="cell-sub" style="margin-top: 4px;">Transfer: {{ str_replace('_', ' ', $domain->transfer_status) }}</div>
                            @endif
                        </td>
                        <td class="num muted">{{ $domain->registered_at?->format('M j, Y') ?? '—' }}</td>
                        <td class="num muted">{{ $domain->expires_at?->format('M j, Y') ?? '—' }}</td>
                        <td>
                            <div class="actions" style="flex-wrap: wrap;">
                                <a href="{{ route('domains.manage', $domain) }}" class="btn btn-outline btn-sm">Manage</a>
                                <form method="POST" action="{{ route('admin.domains.destroy', $domain) }}" onsubmit="return confirm('Release {{ $domain->name }}? The name becomes available to other customers.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Release</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $domains->links('partials.pagination') }}
@endif

@include('admin.partials.bulk-select')
@endsection
