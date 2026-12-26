@extends('layouts.admin')

@section('title', 'Orders')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Orders.</h1>
        <p>Confirm a pending order to activate hosting or register a domain. Cancel a domain order to release the name.</p>
    </div>
</div>

<div class="filter-tabs">
    <a href="{{ route('admin.orders.index') }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['pending', 'active', 'cancelled'] as $tab)
        <a href="{{ route('admin.orders.index', ['status' => $tab]) }}" class="filter-tab {{ $status === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
</div>

@if ($orders->isEmpty())
    <div class="card empty">No orders in this view.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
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
                            @if (! empty($order->meta['registrar']))
                                <div class="cell-sub" style="margin-top: 4px;">Registrar: {{ $order->meta['registrar'] === 'resellerclub' ? 'ResellerClub' : 'manual' }}</div>
                            @endif
                        </td>
                        <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                        <td class="num muted">{{ $order->created_at->format('M j, Y H:i') }}</td>
                        <td><span class="badge badge-{{ $order->status }}">{{ $order->statusLabel() }}</span></td>
                        <td>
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
@endsection
