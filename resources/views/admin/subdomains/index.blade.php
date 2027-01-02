@extends('layouts.admin')

@section('title', 'Subdomains')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Customers</span>
        <h1>Free subdomains.</h1>
        <p>Every free subdomain order, with the customer, the order IP and the site status. Suspend or remove a site when it breaks the <a href="{{ route('subdomains.rules') }}" style="text-decoration: underline;">subdomain rules</a>.</p>
    </div>
    <a href="{{ route('admin.settings.index') }}" class="link-arrow">Subdomain settings →</a>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $orders->total() }}</b>
        <span>Subdomain orders</span>
    </div>
    <div class="mini-stat">
        <b>{{ $openReports }}</b>
        <span>Open abuse reports</span>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Abuse reports</span>
    <h2 style="margin-top: 10px; font-size: 22px;">Reports from visitors</h2>

    @forelse ($reports as $report)
        <div style="border-top: 1px solid var(--border-soft); padding: 12px 0; display: flex; flex-wrap: wrap; gap: 10px; justify-content: space-between; align-items: flex-start;">
            <div>
                <div class="cell-title mono">{{ $report->domain }}</div>
                <div class="hint" style="margin-top: 4px;">
                    {{ $report->reasonLabel() }} · {{ $report->created_at?->format('M j, Y H:i') }}
                    @if ($report->ip) · IP {{ $report->ip }} @endif
                    @if ($report->reporter_email) · {{ $report->reporter_email }} @endif
                </div>
                @if ($report->details)
                    <p class="muted" style="margin-top: 6px; font-size: 14px;">{{ $report->details }}</p>
                @endif
                <span class="badge badge-{{ $report->status === 'open' ? 'pending' : 'active' }}">{{ ucfirst($report->status) }}</span>
            </div>
            @if ($report->status === 'open')
                <form method="POST" action="{{ route('admin.subdomains.reports.resolve', $report) }}">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Mark resolved</button>
                </form>
            @endif
        </div>
    @empty
        <p class="hint" style="margin-top: 10px;">No abuse reports yet.</p>
    @endforelse
</div>

<div class="card">
    <span class="eyebrow">Subdomain orders</span>
    <h2 style="margin-top: 10px; font-size: 22px;">All free subdomains</h2>

    <div class="table-wrap" style="margin-top: 14px;">
        <table class="table">
            <thead>
                <tr>
                    <th>Subdomain</th>
                    <th>Customer</th>
                    <th>Order</th>
                    <th>IP</th>
                    <th>Site</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    @php $account = $accounts[strtolower((string) $order->domain)] ?? null; @endphp
                    <tr>
                        <td>
                            <div class="cell-title mono">{{ $order->domain }}</div>
                            <div class="cell-sub">{{ $order->item_name }}</div>
                        </td>
                        <td>
                            <div>{{ $order->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $order->user->email ?? '—' }}</div>
                        </td>
                        <td>
                            <span class="badge badge-{{ $order->status === 'active' ? 'active' : ($order->status === 'cancelled' ? 'cancelled' : 'pending') }}">{{ $order->statusLabel() }}</span>
                            <div class="cell-sub">{{ $order->created_at?->format('M j, Y') }}</div>
                        </td>
                        <td class="mono muted">{{ $order->meta['ip'] ?? '—' }}</td>
                        <td>
                            @if ($account)
                                <span class="badge badge-{{ $account->isSuspended() ? 'cancelled' : 'active' }}">{{ $account->statusLabel() }}</span>
                                <div class="cell-sub">{{ $account->username ?: '—' }}</div>
                            @else
                                <span class="muted">—</span>
                            @endif
                        </td>
                        <td>
                            <div class="actions">
                                @if ($order->status !== 'cancelled')
                                    @if ($account && ! $account->isSuspended())
                                        <form method="POST" action="{{ route('admin.subdomains.suspend', $order) }}" onsubmit="return confirm('Suspend {{ $order->domain }}? The site goes offline until you resume it.');">
                                            @csrf
                                            <button type="submit" class="btn btn-outline btn-sm">Suspend</button>
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('admin.subdomains.remove', $order) }}" onsubmit="return confirm('Remove {{ $order->domain }}? The site is removed and the order is cancelled.');">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                                    </form>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="muted">No free subdomain orders yet.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div style="margin-top: 14px;">
        {{ $orders->links() }}
    </div>
</div>
@endsection
