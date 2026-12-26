@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Overview</span>
        <h1>Business at a glance.</h1>
        <p>Orders, revenue, domains and customers.</p>
    </div>
    <a href="{{ route('admin.plans.create') }}" class="btn btn-light btn-sm">+ New hosting plan</a>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>${{ number_format((float) $stats['revenue'], 2) }}</b>
        <span>Revenue (active orders)</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['pending'] }}</b>
        <span>Pending orders</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['orders'] }}</b>
        <span>Total orders</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['customers'] }}</b>
        <span>Customers</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['domains'] }}</b>
        <span>Active domains</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['plans'] }}</b>
        <span>Active hosting plans</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['admins'] }}</b>
        <span>Administrators</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['customers'] - $stats['admins'] }}</b>
        <span>Standard customers</span>
    </div>
</div>

<div class="section-tight" style="padding-bottom: 0;">
    <div class="admin-head" style="margin-bottom: 18px;">
        <div>
            <h1 style="font-size: 22px;">Recent orders</h1>
        </div>
        <a href="{{ route('admin.orders.index') }}" class="link-arrow">All orders →</a>
    </div>

    @if ($recentOrders->isEmpty())
        <div class="card empty">No orders yet.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Item</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentOrders as $order)
                        <tr>
                            <td class="num">#{{ $order->id }}</td>
                            <td>
                                <div class="cell-title">{{ $order->user->name ?? 'Deleted user' }}</div>
                                <div class="cell-sub">{{ $order->user->email ?? '' }}</div>
                            </td>
                            <td>
                                <div class="cell-title">{{ $order->item_name }}</div>
                                <div class="cell-sub">{{ ucfirst($order->type) }}</div>
                            </td>
                            <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                            <td><span class="badge badge-{{ $order->status }}">{{ $order->statusLabel() }}</span></td>
                            <td class="num muted">{{ $order->created_at->format('M j, Y') }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="section-tight" style="padding-bottom: 0;">
    <div class="admin-head" style="margin-bottom: 18px;">
        <div>
            <h1 style="font-size: 22px;">Newest customers</h1>
        </div>
        <a href="{{ route('admin.customers.index') }}" class="link-arrow">All customers →</a>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Name</th>
                    <th>Email</th>
                    <th>Role</th>
                    <th>Joined</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($recentCustomers as $user)
                    <tr>
                        <td class="cell-title">{{ $user->name }}</td>
                        <td class="muted">{{ $user->email }}</td>
                        <td>
                            @if ($user->is_admin)
                                <span class="badge badge-white">Admin</span>
                            @else
                                <span class="badge">Customer</span>
                            @endif
                        </td>
                        <td class="num muted">{{ $user->created_at->format('M j, Y') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
