@extends('layouts.admin')

@section('title', 'Reports')

@section('content')
@php
    $maxRevenue = max(1, collect($months)->max('revenue'));
    $maxOrders = max(1, collect($months)->max('orders'));
    $maxCustomers = max(1, collect($months)->max('customers'));
    $ordersTotal = max(1, (int) $orderStatus->sum());
@endphp

<div class="admin-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Business reports.</h1>
        <p>Sales, orders, customers and support over the last six months.</p>
    </div>
    <div class="actions" style="flex-wrap: wrap;">
        <a href="{{ route('admin.reports.revenue') }}" class="btn btn-light btn-sm">Revenue &amp; churn report</a>
        <form method="POST" action="{{ route('admin.renewals.remind') }}" onsubmit="return confirm('Send renewal reminder emails to customers whose services expire in the next 14 days?');">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Send renewal reminders</button>
        </form>
        <form method="POST" action="{{ route('admin.renewals.dunning') }}" onsubmit="return confirm('Run the overdue invoice steps now? Overdue customers get a notice. Services may be suspended when the auto-suspend setting is on.');">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Run overdue steps now</button>
        </form>
    </div>
</div>
<p class="hint" style="margin-bottom: 18px;">Renewal reminders go out once a day by themselves. Use the button to send them now. Customers get one email for all their services that expire in the next 14 days.</p>

<div class="admin-stats">
    <div class="mini-stat">
        <b>${{ number_format($totals['paid'], 2) }}</b>
        <span>Paid invoices</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format($totals['unpaid'], 2) }}</b>
        <span>Unpaid invoices</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format($totals['active_order_value'], 2) }}</b>
        <span>Active orders value</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['orders'] }}</b>
        <span>Total orders</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['pending_orders'] }}</b>
        <span>Pending orders</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['customers'] }}</b>
        <span>Customers</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['domains_active'] }}</b>
        <span>Active domains</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['tickets_open'] }}</b>
        <span>Open tickets</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format($totals['promo_discount'], 2) }}</b>
        <span>Promo discounts given</span>
    </div>
</div>

<div class="grid grid-2" style="align-items: start;">
    <div class="card">
        <span class="eyebrow">Paid revenue by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['revenue'] / $maxRevenue * 100) }}%;"></div></div>
                    <span class="bar-value">${{ number_format($month['revenue'], 2) }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Orders by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['orders'] / $maxOrders * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $month['orders'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">New customers by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['customers'] / $maxCustomers * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $month['customers'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Orders by status</span>
        <div style="margin-top: 20px;">
            @foreach (['pending', 'active', 'cancelled'] as $status)
                <div class="bar-row">
                    <span class="bar-label">{{ ucfirst($status) }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round(($orderStatus[$status] ?? 0) / $ordersTotal * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $orderStatus[$status] ?? 0 }}</span>
                </div>
            @endforeach

            <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 18px 0;">

            @foreach ($orderTypes as $type => $count)
                <div class="bar-row">
                    <span class="bar-label">{{ ucfirst($type) }} orders</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($count / $ordersTotal * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $count }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Most ordered hosting plans</span>
        <div class="table-wrap" style="margin-top: 16px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Plan</th>
                        <th>Price</th>
                        <th>Orders</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($topPlans as $plan)
                        <tr>
                            <td class="cell-title">{{ $plan->name }}</td>
                            <td class="num muted">${{ number_format((float) $plan->price, 2) }}</td>
                            <td class="num">{{ $plan->orders_count }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="muted">No plans yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Promo codes</span>
        @if ($promoCodes->isEmpty())
            <p class="hint" style="margin-top: 12px;">No invoice has used a promo code yet.</p>
        @else
            <div class="table-wrap" style="margin-top: 16px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th class="num">Invoices</th>
                            <th class="num">Paid</th>
                            <th class="num">Discount given</th>
                            <th class="num">Paid revenue</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($promoCodes as $row)
                            <tr>
                                <td class="cell-title">{{ $row['code'] }}</td>
                                <td class="num">{{ $row['invoices'] }}</td>
                                <td class="num">{{ $row['paid'] }}</td>
                                <td class="num">${{ number_format($row['discount'], 2) }}</td>
                                <td class="num">${{ number_format($row['revenue'], 2) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="hint" style="margin-top: 14px;">Total discount given: ${{ number_format($totals['promo_discount'], 2) }} · Paid revenue with promo codes: ${{ number_format($totals['promo_revenue'], 2) }}. Cancelled invoices are not counted.</p>
        @endif
    </div>

    <div class="card">
        <span class="eyebrow">Domains by extension</span>
        <div class="table-wrap" style="margin-top: 16px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Extension</th>
                        <th>Domains</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($tlds as $row)
                        <tr>
                            <td class="cell-title">.{{ $row->tld }}</td>
                            <td class="num">{{ $row->total }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="2" class="muted">No domains yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <p class="hint" style="margin-top: 18px;">
            Support: {{ $totals['tickets_open'] }} open · {{ $totals['tickets_answered'] }} answered · {{ $totals['tickets_closed'] }} closed.
            Domains: {{ $totals['domains_active'] }} active · {{ $totals['domains_reserved'] }} reserved.
        </p>
    </div>

    <div class="card">
        <span class="eyebrow">Support quality</span>
        <div class="admin-stats" style="margin-top: 16px;">
            <div class="mini-stat">
                <b>{{ $support['avg_first_reply'] !== null ? $support['avg_first_reply'].' h' : '—' }}</b>
                <span>Average first reply</span>
            </div>
            <div class="mini-stat">
                <b>{{ $support['avg_close'] !== null ? $support['avg_close'].' h' : '—' }}</b>
                <span>Average time to close</span>
            </div>
            <div class="mini-stat">
                <b>{{ $support['avg_rating'] !== null ? $support['avg_rating'].' / 5' : '—' }}</b>
                <span>Average rating ({{ $support['rated'] }} rated)</span>
            </div>
        </div>

        @if ($support['recent']->isEmpty())
            <p class="hint" style="margin-top: 14px;">No customer ratings yet. Customers can rate a ticket after they close it.</p>
        @else
            <div class="table-wrap" style="margin-top: 16px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Ticket</th>
                            <th>Rating</th>
                            <th>Comment</th>
                            <th>When</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($support['recent'] as $rating)
                            <tr>
                                <td class="cell-title">{{ $rating->ticket->subject ?? 'Deleted ticket' }}</td>
                                <td class="num">{{ $rating->rating }} / 5</td>
                                <td class="muted">{{ $rating->comment ?: '—' }}</td>
                                <td class="num muted">{{ $rating->created_at->format('M j, Y') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
        <p class="hint" style="margin-top: 12px;">First reply time counts the first public staff reply. Close time counts tickets closed after this update.</p>
    </div>

    <div class="card">
        <span class="eyebrow">Growth</span>
        <div class="admin-stats" style="margin-top: 16px;">
            <div class="mini-stat">
                <b>{{ $growth['referrals_rewarded'] }}</b>
                <span>Referrals rewarded</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['referral_coupons_used'] }} / {{ $growth['referral_coupons'] }}</b>
                <span>Referral coupons used</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['carts_saved'] }}</b>
                <span>Saved carts</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['carts_reminded'] }}</b>
                <span>Cart emails sent</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['carts_restored'] }}</b>
                <span>Carts restored</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['carts_converted'] }}</b>
                <span>Carts turned into orders</span>
            </div>
            <div class="mini-stat">
                <b>{{ $growth['offer_views'] }}</b>
                <span>Offer page views</span>
            </div>
        </div>

        @if ($growth['top_offers']->isNotEmpty())
            <div class="table-wrap" style="margin-top: 16px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Offer code</th>
                            <th class="num">Views</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($growth['top_offers'] as $offer)
                            <tr>
                                <td class="cell-title">{{ $offer->code }}</td>
                                <td class="num">{{ $offer->total }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="hint" style="margin-top: 14px;">No offer page views yet. Share an offer link like /offers/CODE.</p>
        @endif
        <p class="hint" style="margin-top: 12px;">Referral coupons come from the referral program. A cart counts as converted when the visitor places an order in the same visit.</p>
    </div>
</div>
@endsection
