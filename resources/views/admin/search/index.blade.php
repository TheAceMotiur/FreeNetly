@extends('layouts.admin')

@section('title', 'Search')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Overview</span>
        <h1>Search.</h1>
        <p>Find customers, orders, invoices, domains, hosting accounts and tickets in one place.</p>
    </div>
</div>

<form method="GET" action="{{ route('admin.search') }}" class="actions" style="margin-bottom: 22px; max-width: 620px;">
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Name, email, domain, invoice number, order or ticket id" aria-label="Search everything" style="flex: 1; min-width: 0;" autofocus>
    <button type="submit" class="btn btn-light btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.search') }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

@if ($q !== '' && mb_strlen($q) < 2)
    <div class="card empty">Type at least two characters.</div>
@elseif ($results === null)
    <div class="card empty">Type a name, domain, email or number above to start.</div>
@else
    @php
        $sections = [
            ['key' => 'customers', 'title' => 'Customers', 'route' => $q !== '' ? route('admin.customers.index', ['q' => $q]) : null, 'routeLabel' => 'All customers'],
            ['key' => 'invoices', 'title' => 'Invoices', 'route' => route('admin.invoices.index', ['q' => $q]), 'routeLabel' => 'All invoices'],
            ['key' => 'orders', 'title' => 'Orders', 'route' => route('admin.orders.index', ['q' => $q]), 'routeLabel' => 'All orders'],
            ['key' => 'domains', 'title' => 'Domains', 'route' => route('admin.domains.index', ['q' => $q]), 'routeLabel' => 'All domains'],
            ['key' => 'accounts', 'title' => 'Hosting accounts', 'route' => route('admin.hosting-accounts.index', ['q' => $q]), 'routeLabel' => 'All hosting accounts'],
            ['key' => 'tickets', 'title' => 'Tickets', 'route' => route('admin.tickets.index', ['q' => $q]), 'routeLabel' => 'All tickets'],
        ];
        $total = collect($results)->sum(fn ($items) => $items->count());
    @endphp

    @if ($total === 0)
        <div class="card empty">Nothing matches “{{ $q }}”.</div>
    @else
        <p class="hint" style="margin-bottom: 16px;">{{ $total }} result(s) for “{{ $q }}”. Showing up to 5 in each group.</p>

        @foreach ($sections as $section)
            @php
                $items = $results[$section['key']];
            @endphp
            <div class="card" style="margin-bottom: 16px;">
                <div style="display: flex; justify-content: space-between; align-items: center; gap: 12px;">
                    <span class="eyebrow">{{ $section['title'] }} ({{ $items->count() }})</span>
                    <a href="{{ $section['route'] }}" class="btn btn-outline btn-sm">{{ $section['routeLabel'] }}</a>
                </div>

                @if ($items->isEmpty())
                    <p class="hint" style="margin-top: 10px;">No match here.</p>
                @else
                    <div style="margin-top: 10px;">
                        @foreach ($items as $item)
                            @if ($section['key'] === 'customers')
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title">{{ $item->name }}</div>
                                        <div class="cell-sub">{{ $item->email }} · {{ $item->roleLabel() }}</div>
                                    </div>
                                    <a href="{{ route('admin.customers.index', ['q' => $item->email]) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @elseif ($section['key'] === 'invoices')
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title mono">{{ $item->number }}</div>
                                        <div class="cell-sub">{{ $item->user->name ?? 'Deleted user' }} · ${{ number_format((float) $item->amount, 2) }} · {{ $item->statusLabel() }}</div>
                                    </div>
                                    <a href="{{ route('invoices.show', $item) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @elseif ($section['key'] === 'orders')
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title">#{{ $item->id }} · {{ $item->item_name }}</div>
                                        <div class="cell-sub">{{ $item->user->name ?? 'Deleted user' }} · ${{ number_format((float) $item->amount, 2) }} · {{ $item->statusLabel() }}@if ($item->domain) · {{ $item->domain }}@endif</div>
                                    </div>
                                    <a href="{{ route('admin.orders.index', ['q' => (string) $item->id]) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @elseif ($section['key'] === 'domains')
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title mono">{{ $item->name }}</div>
                                        <div class="cell-sub">{{ $item->user->name ?? 'Deleted user' }} · {{ ucfirst($item->status) }}</div>
                                    </div>
                                    <a href="{{ route('admin.domains.index', ['q' => $item->name]) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @elseif ($section['key'] === 'accounts')
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title">{{ $item->domain }}</div>
                                        <div class="cell-sub">{{ $item->username }} · {{ $item->user->name ?? 'Unassigned' }} · {{ $item->statusLabel() }}</div>
                                    </div>
                                    <a href="{{ route('admin.hosting-accounts.index', ['q' => $item->domain]) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @else
                                <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                                    <div>
                                        <div class="cell-title">#{{ $item->id }} · {{ $item->subject }}</div>
                                        <div class="cell-sub">{{ $item->user->name ?? 'Deleted user' }} · {{ $item->statusLabel() }}</div>
                                    </div>
                                    <a href="{{ route('admin.tickets.show', $item) }}" class="btn btn-outline btn-sm">Open</a>
                                </div>
                            @endif
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    @endif
@endif
@endsection
