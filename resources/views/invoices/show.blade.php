@extends('layouts.app')

@section('title', 'Invoice '.$invoice->number)

@section('content')
<style>
@media print {
    .site-header, .site-footer, .no-print { display: none !important; }
    body { background: #fff !important; color: #111 !important; }
    .invoice-card { border: 0 !important; }
}
</style>

<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Invoice</span>
        <h1>{{ $invoice->number }}.</h1>
        <p>
            @if ($invoice->status === 'paid')
                This invoice is paid.
            @elseif ($invoice->status === 'cancelled')
                This invoice is cancelled.
            @else
                This invoice waits for payment.
            @endif
        </p>

        <div class="form-actions no-print" style="margin-top: 20px;">
            <a href="{{ auth()->user()->is_admin ? route('admin.invoices.index') : route('invoices.index') }}" class="btn btn-outline btn-sm">Back to invoices</a>
            <button type="button" class="btn btn-light btn-sm" onclick="window.print()">Print / Save PDF</button>
            @if ($invoice->user_id === auth()->id() && $invoice->status === 'unpaid')
                <form method="POST" action="{{ route('invoices.cancel', $invoice) }}" onsubmit="return confirm('Cancel invoice {{ $invoice->number }}? Pending orders on it are cancelled too.');">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Cancel invoice</button>
                </form>
            @endif
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @php($subtotal = $invoice->orders->sum(fn ($order) => (float) $order->amount))

        <div class="card invoice-card">
            <div style="display: flex; flex-wrap: wrap; gap: 18px; justify-content: space-between; align-items: flex-start;">
                <div>
                    <div class="brand"><span class="brand-mark">/</span> OneNetly</div>
                    <p class="muted" style="font-size: 14px; margin-top: 10px;">Web hosting and domain names.<br>{{ config('mail.from.address') }}</p>
                </div>
                <div style="text-align: right;">
                    <span class="eyebrow">Invoice</span>
                    <div class="mono" style="font-size: 20px; margin-top: 8px;">{{ $invoice->number }}</div>
                    <div style="margin-top: 10px;">
                        <span class="badge badge-{{ $invoice->status === 'paid' ? 'active' : ($invoice->status === 'cancelled' ? 'cancelled' : 'pending') }}">{{ $invoice->statusLabel() }}</span>
                    </div>
                </div>
            </div>

            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); margin-top: 28px; gap: 24px;">
                <div>
                    <span class="eyebrow">Billed to</span>
                    <div style="margin-top: 10px;">
                        <div class="cell-title">{{ $invoice->user->name ?? 'Deleted user' }}</div>
                        <div class="cell-sub">{{ $invoice->user->email ?? '' }}</div>
                    </div>
                </div>
                <div>
                    <dl class="kv" style="margin: 0;">
                        <dt>Issued</dt>
                        <dd>{{ $invoice->created_at?->format('M j, Y') ?? '—' }}</dd>
                        <dt>Due date</dt>
                        <dd>{{ $invoice->due_date?->format('M j, Y') ?? '—' }}</dd>
                        <dt>Paid on</dt>
                        <dd>{{ $invoice->paid_at?->format('M j, Y') ?? '—' }}</dd>
                        @if ($invoice->cancelled_at)
                            <dt>Cancelled on</dt>
                            <dd>{{ $invoice->cancelled_at->format('M j, Y') }}</dd>
                        @endif
                    </dl>
                </div>
            </div>

            <div class="table-wrap" style="margin-top: 28px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Item</th>
                            <th>Details</th>
                            <th class="num">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($invoice->orders as $order)
                            <tr>
                                <td class="cell-title">{{ $order->item_name }}</td>
                                <td class="muted" style="font-size: 14px;">
                                    {{ ucfirst($order->type) }}
                                    @if ($order->type === 'hosting')
                                        · {{ $order->domain ? $order->domain.' · ' : '' }}monthly
                                    @else
                                        · {{ $order->meta['years'] ?? 1 }} year registration
                                    @endif
                                    · {{ $order->statusLabel() }}
                                </td>
                                <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="muted">No items on this invoice.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div style="max-width: 340px; margin-left: auto; margin-top: 22px;">
                <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                    <span class="muted">Subtotal</span>
                    <span class="mono">${{ number_format((float) $subtotal, 2) }}</span>
                </div>

                @if ((float) $invoice->discount > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">Discount{{ $invoice->coupon_code ? ' ('.$invoice->coupon_code.')' : '' }}</span>
                        <span class="mono">-${{ number_format((float) $invoice->discount, 2) }}</span>
                    </div>
                @endif

                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 10px; padding-top: 14px; border-top: 1px solid var(--border-soft);">
                    <span class="muted" style="font-size: 14px;">Total due</span>
                    <span class="mono" style="font-size: 22px;">${{ number_format((float) $invoice->amount, 2) }}</span>
                </div>
            </div>

            @if ($invoice->notes)
                <p class="hint" style="margin-top: 22px;">{{ $invoice->notes }}</p>
            @endif

            <p class="hint" style="margin-top: 22px;">Questions about this invoice? Open a support ticket from your dashboard.</p>
        </div>
    </div>
</section>
@endsection
