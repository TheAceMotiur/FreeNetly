@extends('layouts.admin')

@section('title', 'Orders')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Orders.</h1>
        <p>Confirm a pending order to activate hosting or register a domain. Cancel a domain order to release the name.</p>
    </div>
    <div class="actions">
        <a href="{{ route('admin.orders.export', array_filter(['status' => $status, 'q' => $q])) }}" class="btn btn-outline btn-sm">Export CSV</a>
        <button type="button" class="btn btn-outline btn-sm" data-export-selected data-base="{{ route('admin.orders.export', array_filter(['status' => $status, 'q' => $q])) }}">Export selected</button>
    </div>
</div>

<form method="GET" action="{{ route('admin.orders.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    @if ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Order #, customer, item or domain" aria-label="Search orders" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.orders.index', array_filter(['status' => $status])) }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

<div class="filter-tabs">
    <a href="{{ route('admin.orders.index', array_filter(['q' => $q])) }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['pending', 'active', 'cancelled'] as $tab)
        <a href="{{ route('admin.orders.index', array_filter(['status' => $tab, 'q' => $q])) }}" class="filter-tab {{ $status === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
</div>

@if ($orders->isNotEmpty())
    <form method="POST" action="{{ route('admin.orders.bulk') }}" id="bulk-form" class="actions" style="margin-bottom: 16px; flex-wrap: wrap;" onsubmit="return confirm('Change the status of all ticked orders? Activation and cancellation run for each order.');">
        @csrf
        <select name="status" class="select select-sm" aria-label="New status">
            @foreach (['pending', 'active', 'cancelled'] as $option)
                <option value="{{ $option }}">{{ ucfirst($option) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-outline btn-sm">Change status of ticked orders</button>
    </form>
@endif

@if ($orders->isEmpty())
    <div class="card empty">No orders in this view.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th><input type="checkbox" data-select-all aria-label="Select all orders"></th>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Item</th>
                    <th>Amount</th>
                    <th>Created</th>
                    <th>Status</th>
                    <th>Change status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($orders as $order)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $order->id }}" form="bulk-form" aria-label="Select order {{ $order->id }}"></td>
                        <td class="num">#{{ $order->id }}</td>
                        <td>
                            <div class="cell-title">{{ $order->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $order->user->email ?? '' }}</div>
                        </td>
                        <td>
                            <div class="cell-title">{{ $order->item_name }}</div>
                            <div class="cell-sub">{{ ucfirst($order->type) }}@if ($order->domain) · {{ $order->domain }}@endif</div>
                            @if (! empty($order->meta['freenetly']['status']) && ! empty($order->meta['freenetly']['message']))
                                <div class="cell-sub" style="margin-top: 4px; max-width: 300px;">Panel: {{ $order->meta['freenetly']['message'] }}</div>
                            @endif
                            @if ($order->status === 'pending' && ! empty($order->meta['last_error']['message']))
                                <div class="cell-sub" style="margin-top: 4px; max-width: 300px; color: var(--red);">Activation failed: {{ $order->meta['last_error']['message'] }}</div>
                            @endif
                            @if (! empty($order->meta['registrar']))
                                <div class="cell-sub" style="margin-top: 4px;">Registrar: {{ match ($order->meta['registrar'] ?? 'manual') { 'namesilo' => 'NameSilo', 'resellerclub' => 'ResellerClub', default => 'manual' } }}</div>
                            @endif
                        </td>
                        <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                        <td class="num muted">{{ $order->created_at->format('M j, Y H:i') }}</td>
                        <td><span class="badge badge-{{ $order->status }}">{{ $order->statusLabel() }}</span></td>
                        <td>
                            @if ($order->status === 'pending')
                                <form method="POST" action="{{ route('admin.orders.activate', $order) }}" style="margin-bottom: 8px;" onsubmit="return confirm('Activate order {{ $order->id }}? This creates the panel account or registers the domain.');">
                                    @csrf
                                    <button type="submit" class="btn btn-dark btn-sm">Activate</button>
                                </form>
                            @endif
                            <form method="POST" action="{{ route('admin.orders.status', $order) }}" class="actions">
                                @csrf
                                @method('PATCH')
                                <select name="status" class="select select-sm" aria-label="Status for order {{ $order->id }}">
                                    @foreach (['pending', 'active', 'cancelled'] as $option)
                                        <option value="{{ $option }}" @selected($order->status === $option)>{{ ucfirst($option) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Update</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $orders->links('partials.pagination') }}
@endif

@include('admin.partials.bulk-select')
@endsection
