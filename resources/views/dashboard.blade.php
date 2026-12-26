@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Your workspace</span>
        <h1>Hello, {{ auth()->user()->name }}.</h1>
        <p>Your services, domains and orders in one place.</p>

        <div class="form-actions" style="margin-top: 20px;">
            <a href="{{ route('cart.index') }}" class="btn btn-light btn-sm">Open cart</a>
            <a href="{{ route('invoices.index') }}" class="btn btn-outline btn-sm">Invoices</a>
            <a href="{{ route('tickets.index') }}" class="btn btn-outline btn-sm">Support tickets</a>
            <a href="{{ route('tickets.create') }}" class="btn btn-outline btn-sm">New ticket</a>
            <a href="{{ route('profile.edit') }}" class="btn btn-outline btn-sm">Profile</a>
        </div>

        <div class="mini-stats">
            <div class="mini-stat">
                <b>{{ $orders->where('status', 'active')->count() }}</b>
                <span>Active services</span>
            </div>
            <div class="mini-stat">
                <b>{{ $orders->where('status', 'pending')->count() }}</b>
                <span>Pending orders</span>
            </div>
            <div class="mini-stat">
                <b>{{ $domains->where('status', 'active')->count() }}</b>
                <span>Domains</span>
            </div>
            <div class="mini-stat">
                <b>{{ $unpaidInvoices }}</b>
                <span>Unpaid invoices</span>
            </div>
            <div class="mini-stat">
                <b>{{ $openTickets }}</b>
                <span>Open tickets</span>
            </div>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="section-head" style="margin-bottom: 22px;">
            <h2 style="font-size: 26px; margin-top: 0;">Orders</h2>
        </div>

        @if ($orders->isEmpty())
            <div class="card empty">
                You have no orders yet.
                <a href="{{ route('hosting.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Pick a hosting plan</a>
                or
                <a href="{{ route('domains.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">find a domain</a>.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Item</th>
                            <th>Type</th>
                            <th>Amount</th>
                            <th>Status</th>
                            <th>Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="num">#{{ $order->id }}</td>
                                <td>
                                    <div class="cell-title">{{ $order->item_name }}</div>
                                    @if ($order->type === 'hosting')
                                        <div class="cell-sub">{{ $order->domain ? $order->domain.' · ' : '' }}Monthly billing</div>
                                    @else
                                        <div class="cell-sub">{{ $order->meta['years'] ?? 1 }} year registration</div>
                                    @endif
                                </td>
                                <td><span class="badge">{{ $order->type }}</span></td>
                                <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                                <td><span class="badge badge-{{ $order->status }}">{{ $order->statusLabel() }}</span></td>
                                <td class="num muted">{{ $order->created_at->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="hint" style="margin-top: 14px;">New orders stay pending until our team confirms them. Payment is handled by our team after you order.</p>
    </div>
</section>

<section class="section-tight" style="padding-top: 10px;">
    <div class="wrap">
        <div class="section-head" style="margin-bottom: 22px;">
            <h2 style="font-size: 26px; margin-top: 0;">Domains</h2>
        </div>

        @if ($domains->isEmpty())
            <div class="card empty">
                No domains yet.
                <a href="{{ route('domains.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Search for a name</a>.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Status</th>
                            <th>Registered</th>
                            <th>Expires</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td class="num" style="font-size: 14px;">{{ $domain->name }}</td>
                                <td><span class="badge badge-{{ $domain->status === 'active' ? 'active' : 'pending' }}">{{ $domain->status }}</span></td>
                                <td class="num muted">{{ $domain->registered_at?->format('M j, Y') ?? '—' }}</td>
                                <td class="num muted">{{ $domain->expires_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
@endsection
