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
                <b>{{ $orders->where('status', 'active')->count() + $hostingAccounts->where('status', 'active')->count() }}</b>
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

        @if ($overdueInvoices > 0)
            <div class="card" style="margin-top: 20px; max-width: 720px; border-color: rgba(248, 113, 113, 0.35);">
                <div class="cell-title">You have {{ $overdueInvoices }} overdue invoice(s).</div>
                <p class="hint" style="margin-top: 6px;">Please pay them soon to keep your services active.</p>
                <div class="form-actions" style="margin-top: 12px;">
                    <a href="{{ route('invoices.index') }}" class="btn btn-outline btn-sm">View invoices</a>
                </div>
            </div>
        @endif

        @if ($announcements->isNotEmpty())
            <div style="margin-top: 20px; max-width: 720px;">
                @foreach ($announcements as $announcement)
                    <div class="card" style="margin-bottom: 10px;" data-announcement="{{ $announcement->id }}">
                        <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px;">
                            <div style="flex: 1;">
                                <span class="eyebrow">Announcement</span>
                                <div class="cell-title" style="margin-top: 8px;">{{ $announcement->title }}</div>
                            </div>
                            <button type="button" class="btn btn-outline btn-sm" data-dismiss-announcement aria-label="Dismiss announcement">Dismiss</button>
                        </div>
                        <p class="muted" style="font-size: 14px; margin-top: 6px; white-space: pre-line;">{{ $announcement->body }}</p>
                    </div>
                @endforeach
            </div>
            <script>
                (function () {
                    var key = 'dismissedAnnouncements';
                    var dismissed = [];
                    try { dismissed = JSON.parse(localStorage.getItem(key) || '[]'); } catch (e) {}
                    if (!Array.isArray(dismissed)) { dismissed = []; }
                    document.querySelectorAll('[data-announcement]').forEach(function (card) {
                        var id = card.getAttribute('data-announcement');
                        if (dismissed.indexOf(id) !== -1) { card.style.display = 'none'; return; }
                        var button = card.querySelector('[data-dismiss-announcement]');
                        if (!button) { return; }
                        button.addEventListener('click', function () {
                            card.style.display = 'none';
                            if (dismissed.indexOf(id) === -1) { dismissed.push(id); }
                            try { localStorage.setItem(key, JSON.stringify(dismissed)); } catch (e) {}
                        });
                    });
                })();
            </script>
        @endif

        @if ($expiringOrders->isNotEmpty() || $expiringDomains->isNotEmpty())
            <div class="card" style="margin-top: 20px; max-width: 720px; border-color: rgba(248, 113, 113, 0.35);">
                <span class="eyebrow">Expiring soon</span>
                <p class="hint" style="margin-top: 6px;">These services end in the next 14 days. Renew now so they stay active.</p>
                @foreach ($expiringOrders as $expiringOrder)
                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border-soft);">
                        <div>
                            <div class="cell-title">{{ $expiringOrder->item_name }}</div>
                            <div class="cell-sub">{{ $expiringOrder->domain }} · renews {{ $expiringOrder->renews_at->format('M j, Y') }}</div>
                        </div>
                        <form method="POST" action="{{ route('renewals.order', $expiringOrder) }}">
                            @csrf
                            <button type="submit" class="btn btn-light btn-sm">Renew now</button>
                        </form>
                    </div>
                @endforeach
                @foreach ($expiringDomains as $expiringDomain)
                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border-soft);">
                        <div>
                            <div class="cell-title">{{ $expiringDomain->name }}</div>
                            <div class="cell-sub">expires {{ $expiringDomain->expires_at->format('M j, Y') }}</div>
                        </div>
                        <form method="POST" action="{{ route('renewals.domain', $expiringDomain) }}">
                            @csrf
                            <button type="submit" class="btn btn-light btn-sm">Renew now</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif

        @if ($referralLink)
            <div class="card" style="margin-top: 20px; max-width: 720px;">
                <span class="eyebrow">Invite friends</span>
                <p class="muted" style="font-size: 14px; margin-top: 8px;">Share your link. When a friend places a first paid order, you get a coupon for your next order.</p>
                <div class="actions" style="margin-top: 12px;">
                    <input id="referral_link" class="input" type="text" readonly value="{{ $referralLink }}" onclick="this.select()" aria-label="Your referral link" style="flex: 1; min-width: 0;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="var i=document.getElementById('referral_link'); i.select(); if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(i.value); } else { document.execCommand('copy'); } this.textContent='Copied'; setTimeout(function(){ this.textContent='Copy link'; }.bind(this), 1500);">Copy link</button>
                </div>
                <p class="hint" style="margin-top: 8px;">Friends who joined with your link: {{ $referrals }}.</p>
            </div>
        @endif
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
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($orders as $order)
                            <tr>
                                <td class="num">#{{ $order->id }}</td>
                                <td>
                                    <div class="cell-title">{{ $order->item_name }}</div>
                                    @if ($order->type === 'hosting')
                                        @php
                                            $hostingNote = $order->domain ? $order->domain.' · Monthly billing' : 'Monthly billing';
                                            if ($order->status === 'active') {
                                                $hostingNote .= empty($order->meta['renewal'])
                                                    ? ' · Renews '.($order->renews_at ?? $order->created_at->copy()->addMonth())->format('M j, Y')
                                                    : ' · Renewal invoice';
                                            }
                                        @endphp
                                        <div class="cell-sub">{{ $hostingNote }}</div>
                                    @elseif ($order->type === 'addon')
                                        <div class="cell-sub">One-time extra</div>
                                    @else
                                        <div class="cell-sub">{{ $order->meta['years'] ?? 1 }} year {{ ! empty($order->meta['renewal']) ? 'renewal' : 'registration' }}</div>
                                    @endif
                                </td>
                                <td><span class="badge">{{ $order->type }}</span></td>
                                <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                                <td><span class="badge badge-{{ $order->status }}">{{ $order->statusLabel() }}</span></td>
                                <td class="num muted">{{ $order->created_at->format('M j, Y') }}</td>
                                <td>
                                    @if ($order->type === 'hosting' && $order->status === 'active' && empty($order->meta['renewal']))
                                        <div class="actions" style="flex-wrap: wrap;">
                                            <form method="POST" action="{{ route('renewals.order', $order) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">Renew</button>
                                            </form>
                                            <a href="{{ route('hosting.change', $order) }}" class="btn btn-outline btn-sm">Change plan</a>
                                            @if ($order->auto_renew)
                                                <form method="POST" action="{{ route('orders.auto-renew.cancel', $order) }}" onsubmit="return confirm('Turn off auto-renew for {{ $order->item_name }}?');">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Auto-renew: on</button>
                                                </form>
                                            @else
                                                <form method="POST" action="{{ route('orders.auto-renew', $order) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm" title="Open Polar to save your card for monthly billing">Set up auto-renew</button>
                                                </form>
                                            @endif
                                        </div>
                                        @if (! empty($order->meta['pending_plan_name']))
                                            <div class="cell-sub" style="margin-top: 6px;">Switches to {{ $order->meta['pending_plan_name'] }} at the next renewal.</div>
                                        @endif
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="hint" style="margin-top: 14px;">New orders stay pending until our team confirms them. Payment is handled by our team after you order. Click Renew on an active service to get a renewal invoice. The service is extended when the invoice is paid.</p>
    </div>
</section>

<section class="section-tight" style="padding-top: 10px;">
    <div class="wrap">
        <div class="section-head" style="margin-bottom: 22px;">
            <h2 style="font-size: 26px; margin-top: 0;">Hosting services</h2>
        </div>

        @if ($hostingAccounts->isEmpty())
            <div class="card empty">No hosting services are linked to your account yet.</div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Panel username</th>
                            <th>Package</th>
                            <th>Disk</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($hostingAccounts as $account)
                            <tr>
                                <td>
                                    <div class="cell-title">{{ $account->domain }}</div>
                                    @if ($account->started_at)
                                        <div class="cell-sub">Since {{ $account->started_at->format('M j, Y') }}</div>
                                    @endif
                                </td>
                                <td class="mono muted">
                                    {{ $account->username }}
                                    @if ($account->ip)
                                        <div class="cell-sub">IP {{ $account->ip }}</div>
                                    @endif
                                </td>
                                <td class="muted">{{ $account->package ?? '—' }}</td>
                                <td class="num muted">{{ $account->diskLabel() ?? '—' }}</td>
                                <td>
                                    <span class="badge badge-{{ $account->isSuspended() ? 'cancelled' : 'active' }}">{{ $account->statusLabel() }}</span>
                                    @if ($account->isSuspended() && $account->suspend_reason)
                                        <div class="cell-sub" style="margin-top: 4px; max-width: 180px;">{{ $account->suspend_reason }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="actions">
                                        @if (! $account->isSuspended())
                                            <form method="POST" action="{{ route('hosting.login', [$account, 'cpanel']) }}" target="_blank" style="display: inline;">
                                                @csrf
                                                <button type="submit" class="btn btn-light btn-sm">Control Panel</button>
                                            </form>
                                            <form method="POST" action="{{ route('hosting.login', [$account, 'webmail']) }}" target="_blank" style="display: inline;">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">Webmail</button>
                                            </form>
                                        @endif
                                        <a href="{{ route('tickets.create') }}" class="btn btn-outline btn-sm">Support</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        <p class="hint" style="margin-top: 14px;">These hosting accounts are linked to your account from our control panel. The buttons sign you in to the control panel and webmail automatically. If auto login is not available, the login page opens; use your panel username and password. Open a support ticket if something looks wrong.</p>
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
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($domains as $domain)
                            <tr>
                                <td class="num" style="font-size: 14px;">{{ $domain->name }}</td>
                                <td><span class="badge badge-{{ $domain->status === 'active' ? 'active' : 'pending' }}">{{ $domain->status }}</span></td>
                                <td class="num muted">{{ $domain->registered_at?->format('M j, Y') ?? '—' }}</td>
                                <td class="num muted">{{ $domain->expires_at?->format('M j, Y') ?? '—' }}</td>
                                <td>
                                    @if ($domain->status === 'active')
                                        <form method="POST" action="{{ route('renewals.domain', $domain) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline btn-sm">Renew</button>
                                        </form>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</section>
@endsection
