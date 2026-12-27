@extends('layouts.admin')

@section('title', 'Revenue and churn')

@section('content')
@php
    $maxRevenue = max(1, collect($months)->max('revenue'));
    $maxCustomers = max(1, collect($months)->max('new_customers'));
    $maxCancelled = max(1, collect($months)->max('cancelled'));
    $maxChurn = max(1, collect($months)->max('churn'));
@endphp

<div class="admin-head">
    <div>
        <span class="eyebrow">Reports</span>
        <h1>Revenue and churn.</h1>
        <p>Income, new customers, cancelled services, churn and renewal rate for the last 12 months.</p>
    </div>
    <a href="{{ route('admin.reports.index') }}" class="btn btn-outline btn-sm">Back to reports</a>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>${{ number_format($totals['revenue'], 2) }}</b>
        <span>Revenue (12 months)</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format($totals['avg_revenue'], 2) }}</b>
        <span>Average per month</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['new_customers'] }}</b>
        <span>New customers</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['cancelled'] }}</b>
        <span>Services cancelled</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['renewal_rate'] !== null ? $totals['renewal_rate'].'%' : '—' }}</b>
        <span>Renewal rate ({{ $totals['renewal_total'] }} renewal orders)</span>
    </div>
    <div class="mini-stat">
        <b>{{ $totals['active_services'] }}</b>
        <span>Active services now</span>
    </div>
</div>

<div class="grid grid-2" style="align-items: start;">
    <div class="card">
        <span class="eyebrow">Revenue by month</span>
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
        <span class="eyebrow">New customers by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['new_customers'] / $maxCustomers * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $month['new_customers'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Cancelled services by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['cancelled'] / $maxCancelled * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $month['cancelled'] }}</span>
                </div>
            @endforeach
        </div>
    </div>

    <div class="card">
        <span class="eyebrow">Churn rate by month</span>
        <div style="margin-top: 20px;">
            @foreach ($months as $month)
                <div class="bar-row">
                    <span class="bar-label">{{ $month['label'] }}</span>
                    <div class="bar-track"><div class="bar-fill" style="width: {{ round($month['churn'] / $maxChurn * 100) }}%;"></div></div>
                    <span class="bar-value">{{ $month['churn'] }}%</span>
                </div>
            @endforeach
        </div>
        <p class="hint" style="margin-top: 14px;">Churn rate = services cancelled in the month ÷ services that were active at the start of the month.</p>
    </div>
</div>

<div class="card" style="margin-top: 18px;">
    <span class="eyebrow">Month by month</span>
    <div class="table-wrap" style="margin-top: 16px;">
        <table class="table">
            <thead>
                <tr>
                    <th>Month</th>
                    <th class="num">Revenue</th>
                    <th class="num">New customers</th>
                    <th class="num">Cancelled services</th>
                    <th class="num">Churn</th>
                    <th class="num">Renewal orders paid</th>
                    <th class="num">Renewal rate</th>
                </tr>
            </thead>
            <tbody>
                @foreach (array_reverse($months) as $month)
                    <tr>
                        <td class="cell-title">{{ $month['label'] }}</td>
                        <td class="num">${{ number_format($month['revenue'], 2) }}</td>
                        <td class="num">{{ $month['new_customers'] }}</td>
                        <td class="num">{{ $month['cancelled'] }}</td>
                        <td class="num">{{ $month['churn'] }}%</td>
                        <td class="num">{{ $month['renewal_paid'] }} / {{ $month['renewal_total'] }}</td>
                        <td class="num">{{ $month['renewal_rate'] !== null ? $month['renewal_rate'].'%' : '—' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <p class="hint" style="margin-top: 14px;">
        Revenue counts paid invoices only, by the day they were paid. Services are hosting and domain orders. Pending orders are not counted as active.
        Renewal rate = paid renewal orders ÷ renewal orders created in the month.
    </p>
</div>
@endsection
