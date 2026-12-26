@extends('layouts.app')

@section('title', 'Invoices')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Billing</span>
        <h1>Invoices.</h1>
        <p>Every order creates an invoice. An administrator marks it paid when your payment arrives.</p>

        <div class="mini-stats">
            <div class="mini-stat">
                <b>${{ number_format($unpaidTotal, 2) }}</b>
                <span>Unpaid</span>
            </div>
            <div class="mini-stat">
                <b>${{ number_format($paidTotal, 2) }}</b>
                <span>Paid</span>
            </div>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($invoices->isEmpty())
            <div class="card empty">
                No invoices yet.
                <a href="{{ route('hosting.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Pick a hosting plan</a>
                or
                <a href="{{ route('domains.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">find a domain</a>.
            </div>
        @else
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Invoice</th>
                            <th>Items</th>
                            <th>Amount</th>
                            <th>Due</th>
                            <th>Status</th>
                            <th>Paid on</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td class="num" style="font-size: 14px;"><a href="{{ route('invoices.show', $invoice) }}" style="text-decoration: underline; text-underline-offset: 3px;">{{ $invoice->number }}</a></td>
                                <td>
                                    @forelse ($invoice->orders as $order)
                                        <div class="cell-title">{{ $order->item_name }}</div>
                                        <div class="cell-sub">${{ number_format((float) $order->amount, 2) }} · {{ $order->statusLabel() }}</div>
                                    @empty
                                        <span class="muted">—</span>
                                    @endforelse
                                </td>
                                <td class="num">${{ number_format((float) $invoice->amount, 2) }}</td>
                                <td class="num muted">{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</td>
                                <td>
                                    <span class="badge badge-{{ $invoice->status === 'paid' ? 'active' : ($invoice->status === 'cancelled' ? 'cancelled' : 'pending') }}">{{ $invoice->statusLabel() }}</span>
                                    @if ($invoice->isOverdue())
                                        <span class="badge badge-cancelled">Overdue</span>
                                    @endif
                                </td>
                                <td class="num muted">{{ $invoice->paid_at?->format('M j, Y') ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $invoices->links('partials.pagination') }}
        @endif
    </div>
</section>
@endsection
