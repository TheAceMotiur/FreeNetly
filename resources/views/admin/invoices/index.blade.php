@extends('layouts.admin')

@section('title', 'Invoices')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Invoices.</h1>
        <p>Mark an invoice paid when the customer pays. The customer gets an email.</p>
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
</div>

<div class="filter-tabs">
    <a href="{{ route('admin.invoices.index') }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['unpaid', 'paid'] as $tab)
        <a href="{{ route('admin.invoices.index', ['status' => $tab]) }}" class="filter-tab {{ $status === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
</div>

@if ($invoices->isEmpty())
    <div class="card empty">No invoices in this view.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Invoice</th>
                    <th>Customer</th>
                    <th>Items</th>
                    <th>Amount</th>
                    <th>Due</th>
                    <th>Status</th>
                    <th>Change status</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoices as $invoice)
                    <tr>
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
                        <td class="num">${{ number_format((float) $invoice->amount, 2) }}</td>
                        <td class="num muted">{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</td>
                        <td><span class="badge badge-{{ $invoice->status === 'paid' ? 'active' : 'pending' }}">{{ $invoice->statusLabel() }}</span></td>
                        <td>
                            <form method="POST" action="{{ route('admin.invoices.status', $invoice) }}" class="actions">
                                @csrf
                                @method('PATCH')
                                <select name="status" class="select select-sm" aria-label="Status for invoice {{ $invoice->number }}">
                                    @foreach (['unpaid', 'paid'] as $option)
                                        <option value="{{ $option }}" @selected($invoice->status === $option)>{{ ucfirst($option) }}</option>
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

    {{ $invoices->links('partials.pagination') }}
@endif
@endsection
