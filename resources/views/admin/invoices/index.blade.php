@extends('layouts.admin')

@section('title', 'Invoices')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Invoices.</h1>
        <p>Mark an invoice paid when the customer pays. Send a payment reminder when it is late.</p>
    </div>
    <div class="actions" style="flex-wrap: wrap;">
        <form method="POST" action="{{ route('admin.invoices.reconcile') }}">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Check Polar payments</button>
        </form>
        <form method="POST" action="{{ route('admin.invoices.retry-pending') }}">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Retry pending orders</button>
        </form>
        <a href="{{ route('admin.invoices.export', array_filter(['status' => $overdue ? 'overdue' : $status, 'q' => $q])) }}" class="btn btn-outline btn-sm">Export CSV</a>
        <button type="button" class="btn btn-outline btn-sm" data-export-selected data-base="{{ route('admin.invoices.export', array_filter(['status' => $overdue ? 'overdue' : $status, 'q' => $q])) }}">Export selected</button>
    </div>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>${{ number_format($totals['paid'], 2) }}</b>
        <span>Paid</span>
    </div>
    <div class="mini-stat">
        <b>${{ number_format($totals['unpaid'], 2) }}</b>
        <span>Unpaid</span>
    </div>
    <div class="mini-stat">
        <b>{{ $overdueCount }}</b>
        <span>Overdue unpaid</span>
    </div>
</div>

<form method="GET" action="{{ route('admin.invoices.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    @if ($overdue)
        <input type="hidden" name="status" value="overdue">
    @elseif ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Invoice, customer, promo code or item" aria-label="Search invoices" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.invoices.index', array_filter(['status' => $overdue ? 'overdue' : $status])) }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

@php($currentFilter = $overdue ? 'overdue' : $status)
<div class="filter-tabs">
    <a href="{{ route('admin.invoices.index', array_filter(['q' => $q])) }}" class="filter-tab {{ $currentFilter === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['unpaid', 'paid', 'cancelled'] as $tab)
        <a href="{{ route('admin.invoices.index', array_filter(['status' => $tab, 'q' => $q])) }}" class="filter-tab {{ $currentFilter === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
    <a href="{{ route('admin.invoices.index', array_filter(['status' => 'overdue', 'q' => $q])) }}" class="filter-tab {{ $currentFilter === 'overdue' ? 'active' : '' }}">
        Overdue <span class="count">{{ $overdueCount }}</span>
    </a>
</div>

@if ($invoices->isNotEmpty())
    <form method="POST" action="{{ route('admin.invoices.bulk') }}" id="bulk-form" class="actions" style="margin-bottom: 16px; flex-wrap: wrap;" onsubmit="return confirm('Change the status of all ticked invoices? Marking paid activates orders and emails customers.');">
        @csrf
        <select name="status" class="select select-sm" aria-label="New invoice status">
            @foreach (\App\Models\Invoice::STATUSES as $option)
                <option value="{{ $option }}">{{ ucfirst($option) }}</option>
            @endforeach
        </select>
        <button type="submit" class="btn btn-outline btn-sm">Change status of ticked invoices</button>
    </form>
@endif

@if ($invoices->isEmpty())
    <div class="card empty">No invoices in this view.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th><input type="checkbox" data-select-all aria-label="Select all invoices"></th>
                    <th>Invoice</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Amount</th>
                    <th>Due</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoices as $invoice)
                    <tr>
                        <td><input type="checkbox" name="ids[]" value="{{ $invoice->id }}" form="bulk-form" aria-label="Select invoice {{ $invoice->number }}"></td>
                        <td class="num" style="font-size: 14px;"><a href="{{ route('invoices.show', $invoice) }}" style="text-decoration: underline; text-underline-offset: 3px;">{{ $invoice->number }}</a></td>
                        <td>
                            <div class="cell-title">{{ $invoice->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $invoice->user->email ?? '' }}</div>
                        </td>
                        <td>
                            @forelse ($invoice->orders as $order)
                                <div class="cell-title">{{ $order->item_name }}</div>
                                <div class="cell-sub">{{ $order->statusLabel() }} · ${{ number_format((float) $order->amount, 2) }}</div>
                            @empty
                                <span class="muted">—</span>
                            @endforelse
                        </td>
                        <td class="num">
                            ${{ number_format((float) $invoice->amount, 2) }}
                            @if ($invoice->paymentMethodLabel())
                                <div class="cell-sub">{{ $invoice->paymentMethodLabel() }}@if ($invoice->payment_reference) · {{ $invoice->payment_reference }}@endif</div>
                            @endif
                        </td>
                        <td class="num muted">{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</td>
                        <td>
                            <span class="badge badge-{{ $invoice->status === 'paid' ? 'active' : ($invoice->status === 'cancelled' ? 'cancelled' : 'pending') }}">{{ $invoice->statusLabel() }}</span>
                            @if ($invoice->isOverdue())
                                <span class="badge badge-cancelled">Overdue</span>
                            @endif
                            @if ($invoice->reminded_at)
                                <div class="cell-sub" style="margin-top: 4px;">Reminded {{ $invoice->reminded_at->format('M j') }}</div>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('admin.invoices.status', $invoice) }}" class="actions">
                                @csrf
                                @method('PATCH')
                                <select name="status" class="select select-sm" aria-label="Status for invoice {{ $invoice->number }}">
                                    @foreach (\App\Models\Invoice::STATUSES as $option)
                                        <option value="{{ $option }}" @selected($invoice->status === $option)>{{ ucfirst($option) }}</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Update</button>
                            </form>
                            @if ($invoice->status === 'unpaid')
                                <form method="POST" action="{{ route('admin.invoices.remind', $invoice) }}" style="margin-top: 8px;">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm">Send reminder</button>
                                </form>
                                <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" style="margin-top: 8px;" onsubmit="return confirm('Mark invoice {{ $invoice->number }} as paid? The customer gets an email and pending orders are activated.');">
                                    @csrf
                                    <button type="submit" class="btn btn-light btn-sm">Mark paid</button>
                                </form>
                                @if ($invoice->polar_checkout_id)
                                    <form method="POST" action="{{ route('admin.invoices.check-payment', $invoice) }}" style="margin-top: 8px;">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">Check at Polar</button>
                                    </form>
                                @endif
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $invoices->links('partials.pagination') }}
@endif

@include('admin.partials.bulk-select')
@endsection
