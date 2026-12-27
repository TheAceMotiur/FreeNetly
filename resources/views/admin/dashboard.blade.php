@extends('layouts.admin')

@section('title', 'Dashboard')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Overview</span>
        <h1>Business at a glance.</h1>
        <p>Orders, revenue, domains, tickets and invoices.</p>
    </div>
    <div class="actions">
        <a href="{{ route('admin.plans.create') }}" class="btn btn-light btn-sm">+ New hosting plan</a>
        <a href="{{ route('admin.discounts.index') }}" class="btn btn-outline btn-sm">New promo code</a>
        <a href="{{ route('admin.tickets.index') }}" class="btn btn-outline btn-sm">Tickets</a>
        <a href="{{ route('admin.invoices.index') }}" class="btn btn-outline btn-sm">Invoices</a>
    </div>
</div>

@if (($stats['paid_pending'] ?? 0) > 0)
    <div class="card" style="margin-bottom: 18px; border-color: rgba(248, 113, 113, 0.35);">
        <div class="cell-title">{{ $stats['paid_pending'] }} paid invoice(s) still have pending orders.</div>
        <p class="hint" style="margin-top: 6px;">Money is in, but a service still waits for activation. Retry it now.</p>
        <div class="form-actions" style="margin-top: 12px;">
            <form method="POST" action="{{ route('admin.invoices.retry-pending') }}">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">Retry pending orders</button>
            </form>
            <a href="{{ route('admin.health.index') }}" class="btn btn-outline btn-sm">Open health page</a>
        </div>
    </div>
@endif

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
        <b>{{ $stats['open_tickets'] }}</b>
        <span>Open tickets</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format((float) $stats['unpaid_total'], 2) }}</b>
        <span>{{ $stats['unpaid_invoices'] }} unpaid invoice(s)</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['overdue_invoices'] }}</b>
        <span>Overdue invoices</span>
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
            <h1 style="font-size: 22px;">Support tickets</h1>
        </div>
        <a href="{{ route('admin.tickets.index') }}" class="link-arrow">All tickets →</a>
    </div>

    @if ($recentTickets->isEmpty())
        <div class="card empty">No tickets yet.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Customer</th>
                        <th>Subject</th>
                        <th>Priority</th>
                        <th>Status</th>
                        <th>Updated</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentTickets as $ticket)
                        <tr>
                            <td class="num">#{{ $ticket->id }}</td>
                            <td>
                                <div class="cell-title">{{ $ticket->user->name ?? 'Deleted user' }}</div>
                                <div class="cell-sub">{{ $ticket->user->email ?? '' }}</div>
                            </td>
                            <td class="cell-title">{{ $ticket->subject }}</td>
                            <td><span class="badge">{{ $ticket->priority }}</span></td>
                            <td><span class="badge badge-{{ $ticket->status === 'open' ? 'pending' : ($ticket->status === 'answered' ? 'active' : 'cancelled') }}">{{ $ticket->statusLabel() }}</span></td>
                            <td class="num muted">{{ $ticket->updated_at->format('M j, Y H:i') }}</td>
                            <td><a href="{{ route('admin.tickets.show', $ticket) }}" class="btn btn-outline btn-sm">Open</a></td>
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
            <h1 style="font-size: 22px;">Unpaid invoices</h1>
        </div>
        <a href="{{ route('admin.invoices.index', ['status' => 'unpaid']) }}" class="link-arrow">All unpaid invoices →</a>
    </div>

    @if ($recentUnpaid->isEmpty())
        <div class="card empty">No unpaid invoices.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Invoice</th>
                        <th>Customer</th>
                        <th>Amount</th>
                        <th>Due</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($recentUnpaid as $invoice)
                        <tr>
                            <td class="num" style="font-size: 14px;">{{ $invoice->number }}</td>
                            <td>
                                <div class="cell-title">{{ $invoice->user->name ?? 'Deleted user' }}</div>
                                <div class="cell-sub">{{ $invoice->user->email ?? '' }}</div>
                            </td>
                            <td class="num">${{ number_format((float) $invoice->amount, 2) }}</td>
                            <td class="num muted">{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</td>
                            <td><a href="{{ route('invoices.show', $invoice) }}" class="btn btn-outline btn-sm">Open</a></td>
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
                                <div class="cell-sub">{{ ucfirst($order->type) }} @if (! empty($order->meta['renewal'])) · Renewal @endif</div>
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

<div class="section-tight">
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
