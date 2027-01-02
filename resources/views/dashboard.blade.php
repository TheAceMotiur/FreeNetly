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

        @if ($freeUserPitch ?? false)
            <div class="card" style="margin-top: 20px; max-width: 720px;">
                <span class="eyebrow">Free plan · ad supported</span>
                <div class="cell-title" style="margin-top: 8px;">Remove ads with a paid plan</div>
                <p class="hint" style="margin-top: 6px;">The Free plan shows ads on FreeNetly pages. Paid plans hide all ads for you, allow more free subdomains and come with more resources for your site.</p>
                <div class="form-actions" style="margin-top: 12px;">
                    <a href="{{ route('hosting.index') }}" class="btn btn-light btn-sm">See paid plans</a>
                    @if ($freeUpgradeOrder ?? null)
                        <a href="{{ route('hosting.change', $freeUpgradeOrder) }}" class="btn btn-outline btn-sm">Upgrade this site</a>
                    @endif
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
                <p class="muted" style="font-size: 14px; margin-top: 8px;">Share your link. When a friend places a first paid order, you get account credit for your next order.</p>
                <div class="actions" style="margin-top: 12px;">
                    <input id="referral_link" class="input" type="text" readonly value="{{ $referralLink }}" onclick="this.select()" aria-label="Your referral link" style="flex: 1; min-width: 0;">
                    <button type="button" class="btn btn-outline btn-sm" onclick="var i=document.getElementById('referral_link'); i.select(); if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(i.value); } else { document.execCommand('copy'); } this.textContent='Copied'; setTimeout(function(){ this.textContent='Copy link'; }.bind(this), 1500);">Copy link</button>
                </div>
                <p class="hint" style="margin-top: 8px;">Friends who joined with your link: {{ $referrals }}.</p>
            </div>
        @endif

        <div class="card" style="margin-top: 20px; max-width: 720px;">
            <span class="eyebrow">Account credit</span>
            <p style="margin-top: 8px; font-size: 20px;"><b>${{ number_format($creditBalance ?? 0, 2) }}</b> <span class="muted" style="font-size: 14px;">comes off your next invoice at checkout.</span></p>
            @if (($creditHistory ?? collect())->isNotEmpty())
                <div style="margin-top: 10px;">
                    @foreach ($creditHistory as $credit)
                        <div style="display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; font-size: 13.5px; border-top: 1px solid var(--border-soft);">
                            <span class="muted">{{ $credit->description }} · {{ $credit->created_at->format('M j, Y') }}</span>
                            <span class="mono" style="white-space: nowrap;">{{ (float) $credit->amount >= 0 ? '+' : '−' }}${{ number_format(abs((float) $credit->amount), 2) }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if (($transfers ?? collect())->isNotEmpty())
            <div class="card" style="margin-top: 20px; max-width: 720px;">
                <span class="eyebrow">Domain transfers</span>
                @foreach ($transfers as $transfer)
                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border-soft);">
                        <div>
                            <div class="cell-title mono">{{ $transfer->domain_name }} <span class="badge">{{ $transfer->type === 'out' ? 'Transfer out' : 'Transfer in' }}</span></div>
                            <div class="cell-sub">Status: {{ $transfer->statusLabel() }}@if ($transfer->message) · {{ $transfer->message }}@endif</div>
                            @if ($transfer->auth_code)
                                <div class="cell-sub" style="margin-top: 4px;">Transfer code: <span class="mono" style="user-select: all;">{{ $transfer->auth_code }}</span></div>
                            @endif
                        </div>
                        @if ($transfer->type === 'out' && in_array($transfer->status, ['pending', 'code_ready'], true))
                            <form method="POST" action="{{ route('transfers.cancel', $transfer) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm">Cancel</button>
                            </form>
                        @endif
                    </div>
                @endforeach
                <p class="hint" style="margin-top: 10px;">For a transfer out, unlock the domain and approve the transfer at your new registrar. The transfer code is the password for the move.</p>
            </div>
        @endif

        @if (($refundRequests ?? collect())->isNotEmpty())
            <div class="card" style="margin-top: 20px; max-width: 720px;">
                <span class="eyebrow">Refund and cancel requests</span>
                @foreach ($refundRequests as $refund)
                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: center; padding: 10px 0; border-bottom: 1px solid var(--border-soft);">
                        <div>
                            <div class="cell-title">{{ $refund->typeLabel() }}@if ($refund->invoice) · invoice {{ $refund->invoice->number }}@elseif ($refund->order) · {{ $refund->order->item_name }}@endif</div>
                            <div class="cell-sub">{{ $refund->created_at->format('M j, Y') }} · {{ $refund->statusLabel() }}@if ($refund->admin_note) · {{ $refund->admin_note }}@endif</div>
                        </div>
                        @if ($refund->isPending())
                            <form method="POST" action="{{ route('refunds.withdraw', $refund) }}">
                                @csrf
                                <button type="submit" class="btn btn-outline btn-sm">Withdraw</button>
                            </form>
                        @endif
                    </div>
                    @if (isset($retentionOffers[$refund->id]))
                        @php
                            $offer = $retentionOffers[$refund->id];
                        @endphp
                        <div style="padding: 12px 0 14px; border-bottom: 1px solid var(--border-soft);">
                            <div class="cell-title" style="font-size: 15px;">Stay and get ${{ number_format($offer['amount'], 2) }} account credit</div>
                            <p class="hint" style="margin-top: 4px;">Keep {{ $offer['item'] }} active. We add {{ $offer['percent'] }}% of the price as account credit. It comes off your next invoice. This withdraws your cancel request.</p>
                            <form method="POST" action="{{ route('refunds.accept-offer', $refund) }}" style="margin-top: 8px;" onsubmit="return confirm('Keep the service and get ${{ number_format($offer['amount'], 2) }} account credit?');">
                                @csrf
                                <button type="submit" class="btn btn-light btn-sm">Accept offer and keep the service</button>
                            </form>
                        </div>
                    @endif
                @endforeach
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
                                            $orderIsFree = in_array((int) $order->hosting_plan_id, $freePlanIds ?? [], true);
                                            $hostingNote = $order->domain ? $order->domain.' · Monthly billing' : 'Monthly billing';
                                            if ($orderIsFree) {
                                                $hostingNote = ($order->domain ? $order->domain.' · ' : '').'Free plan · no renewal';
                                            } elseif ($order->status === 'active') {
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
                                            @unless ($orderIsFree)
                                                <form method="POST" action="{{ route('renewals.order', $order) }}">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Renew</button>
                                                </form>
                                            @endunless
                                            <a href="{{ route('hosting.change', $order) }}" class="btn btn-outline btn-sm">{{ $orderIsFree ? 'Upgrade plan' : 'Change plan' }}</a>
                                            @unless ($orderIsFree)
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
                                            @endunless
                                        </div>
                                        @if (! empty($order->meta['pending_plan_name']))
                                            <div class="cell-sub" style="margin-top: 6px; display: flex; gap: 8px; align-items: center; flex-wrap: wrap;">
                                                <span>Switches to {{ $order->meta['pending_plan_name'] }} at the next renewal.</span>
                                                <form method="POST" action="{{ route('hosting.change.cancel', $order) }}" style="display: inline;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Cancel switch</button>
                                                </form>
                                            </div>
                                        @endif
                                        <details style="margin-top: 8px;">
                                            <summary class="hint" style="cursor: pointer;">Cancel this service</summary>
                                            <form method="POST" action="{{ route('orders.cancel-request', $order) }}" style="margin-top: 8px; max-width: 320px;">
                                                @csrf
                                                <textarea name="reason" class="input" rows="2" maxlength="1000" required placeholder="Why do you want to cancel?"></textarea>
                                                <button type="submit" class="btn btn-outline btn-sm" style="margin-top: 6px;">Send cancel request</button>
                                            </form>
                                        </details>
                                    @elseif ($order->type === 'domain' && $order->status === 'active' && empty($order->meta['renewal']) && empty($order->meta['transfer']))
                                        <details>
                                            <summary class="hint" style="cursor: pointer;">Cancel this domain</summary>
                                            <form method="POST" action="{{ route('orders.cancel-request', $order) }}" style="margin-top: 8px; max-width: 320px;">
                                                @csrf
                                                <textarea name="reason" class="input" rows="2" maxlength="1000" required placeholder="Why do you want to cancel?"></textarea>
                                                <button type="submit" class="btn btn-outline btn-sm" style="margin-top: 6px;">Send cancel request</button>
                                            </form>
                                        </details>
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
                            @php
                                $accountOrder = $orders->first(fn ($o) => $o->type === 'hosting'
                                    && $o->status === 'active'
                                    && empty($o->meta['renewal'])
                                    && $o->domain
                                    && strtolower((string) $o->domain) === strtolower((string) $account->domain));
                                $accountIsFree = $accountOrder && in_array((int) $accountOrder->hosting_plan_id, $freePlanIds ?? [], true);
                            @endphp
                            <tr>
                                <td>
                                    <div class="cell-title">{{ $account->domain }}</div>
                                    @if (\App\Support\Subdomains::isSubdomain((string) $account->domain))
                                        <span class="badge badge-active">Free subdomain</span>
                                    @endif
                                    @if ($account->started_at)
                                        <div class="cell-sub">Since {{ $account->started_at->format('M j, Y') }}</div>
                                    @endif
                                </td>
                                <td>
                                    <div class="mono">{{ $account->username ?: '—' }}</div>
                                    @if ($account->ip)
                                        <div class="cell-sub">IP {{ $account->ip }}</div>
                                    @endif
                                </td>
                                <td class="muted">{{ $account->package ?? '—' }}</td>
                                <td class="num muted">
                                    {{ $account->diskLabel() ?? '—' }}
                                    @php $diskPercent = $account->diskPercent(); @endphp
                                    @if ($diskPercent !== null)
                                        <div class="cell-sub">
                                            @if ($diskPercent >= 80)
                                                <span class="badge badge-{{ $diskPercent >= 90 ? 'cancelled' : 'pending' }}">{{ $diskPercent }}% used</span>
                                            @else
                                                {{ $diskPercent }}% used
                                            @endif
                                        </div>
                                    @endif
                                </td>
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
                                            @unless (in_array(strtolower(trim((string) $account->package)), $freePackages ?? [], true))
                                                <form method="POST" action="{{ route('hosting.login', [$account, 'webmail']) }}" target="_blank" style="display: inline;">
                                                    @csrf
                                                    <button type="submit" class="btn btn-outline btn-sm">Webmail</button>
                                                </form>
                                            @endunless
                                        @endif
                                        @if ($accountOrder)
                                            <a href="{{ route('hosting.change', $accountOrder) }}" class="btn btn-outline btn-sm">{{ $accountIsFree ? 'Upgrade plan' : 'Change plan' }}</a>
                                        @endif
                                        <a href="{{ route('hosting.domain.edit', $account) }}" class="btn btn-outline btn-sm">Domain</a>
                                        @if ($accountOrder && \App\Support\Subdomains::isSubdomain((string) $accountOrder->domain))
                                            <form method="POST" action="{{ route('showcase.toggle', $accountOrder) }}" style="display: inline;">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">{{ ! empty($accountOrder->meta['showcase']) ? 'Remove from showcase' : 'List on showcase' }}</button>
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

        @if (($panelUrl ?? '') !== '')
            <p class="hint" style="margin-top: 14px;">These hosting accounts are linked to your account from our control panel. The buttons sign you in to the control panel and webmail automatically. If auto login does not work, open <span class="mono">{{ $panelUrl }}</span> and sign in with the panel username above and your panel password. If you forgot the password, use "Forgot password" on the login page. Open a support ticket if you still cannot log in.</p>
        @else
            <p class="hint" style="margin-top: 14px;">These hosting accounts are linked to your account from our control panel. The buttons sign you in to the control panel and webmail automatically. If auto login does not work, the login page opens; use your panel username and password. Open a support ticket if something looks wrong.</p>
        @endif
    </div>
</section>

<section class="section-tight" style="padding-top: 10px;">
    <div class="wrap">
        <div class="section-head" style="margin-bottom: 22px;">
            <h2 style="font-size: 26px; margin-top: 0;">Domains</h2>
            <a href="{{ route('domains.transfer.create') }}" class="btn btn-outline btn-sm">Transfer a domain in</a>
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
                                        <div class="actions" style="flex-wrap: wrap;">
                                            <a href="{{ route('domains.manage', $domain) }}" class="btn btn-light btn-sm">Manage</a>
                                            <form method="POST" action="{{ route('renewals.domain', $domain) }}">
                                                @csrf
                                                <button type="submit" class="btn btn-outline btn-sm">Renew</button>
                                            </form>
                                            <details>
                                                <summary class="hint" style="cursor: pointer;">Transfer out</summary>
                                                <form method="POST" action="{{ route('domains.transfer-out', $domain) }}" style="margin-top: 8px; min-width: 220px;" onsubmit="return confirm('Ask to move {{ $domain->name }} to another registrar?');">
                                                    @csrf
                                                    <textarea name="reason" class="input" rows="2" maxlength="500" placeholder="New registrar (optional)"></textarea>
                                                    <button type="submit" class="btn btn-outline btn-sm" style="margin-top: 6px;">Send transfer out request</button>
                                                </form>
                                            </details>
                                        </div>
                                    @elseif ($domain->status === 'transferring')
                                        <span class="badge badge-pending">Transfer in progress</span>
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
