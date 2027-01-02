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
            @elseif ($invoice->isOverdue())
                This invoice is overdue. Please pay it as soon as possible.
            @else
                This invoice waits for payment.
            @endif
        </p>

        <div class="form-actions no-print" style="margin-top: 20px;">
            <a href="{{ auth()->user()->is_admin ? route('admin.invoices.index') : route('invoices.index') }}" class="btn btn-outline btn-sm">Back to invoices</a>
            <a href="{{ route('invoices.pdf', $invoice) }}" class="btn btn-light btn-sm">Download PDF</a>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()">Print</button>
            @if ($invoice->user_id === auth()->id() && $invoice->status === 'unpaid')
                @if ($polarReady ?? false)
                    <form method="POST" action="{{ route('invoices.pay', $invoice) }}">
                        @csrf
                        <button type="submit" class="btn btn-light btn-sm">Pay ${{ number_format((float) $invoice->amount, 2) }} with Polar</button>
                    </form>
                @endif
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
        @php
            $extraItems = is_array($invoice->meta['items'] ?? null) ? $invoice->meta['items'] : [];
            $subtotal = $invoice->orders->isNotEmpty()
                ? $invoice->orders->sum(fn ($order) => (float) $order->amount)
                : collect($extraItems)->sum(fn ($item) => (float) ($item['amount'] ?? 0));
            $business = \App\Support\Tax::business();
        @endphp
        <div class="card invoice-card">
            <div style="display: flex; flex-wrap: wrap; gap: 18px; justify-content: space-between; align-items: flex-start;">
                <div>
                    <div class="brand"><span class="brand-mark">/</span> {{ $business['name'] }}</div>
                    <p class="muted" style="font-size: 14px; margin-top: 10px;">
                        Web hosting and domain names.
                        @if ($business['address'] !== '')
                            <br>{!! nl2br(e($business['address'])) !!}
                        @endif
                        @if ($business['email'] !== '')
                            <br>{{ $business['email'] }}
                        @endif
                        @if ($business['tax_number'] !== '')
                            <br>Tax number: {{ $business['tax_number'] }}
                        @endif
                    </p>
                </div>
                <div style="text-align: right;">
                    <span class="eyebrow">Invoice</span>
                    <div class="mono" style="font-size: 20px; margin-top: 8px;">{{ $invoice->number }}</div>
                    <div style="margin-top: 10px;">
                        <span class="badge badge-{{ $invoice->status === 'paid' ? 'active' : ($invoice->status === 'cancelled' ? 'cancelled' : 'pending') }}">{{ $invoice->statusLabel() }}</span>
                        @if ($invoice->isOverdue())
                            <span class="badge badge-cancelled">Overdue</span>
                        @endif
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
                        @if ($invoice->paymentMethodLabel())
                            <dt>Payment method</dt>
                            <dd>{{ $invoice->paymentMethodLabel() }}</dd>
                        @endif
                        @if ($invoice->payment_reference)
                            <dt>Reference</dt>
                            <dd>{{ $invoice->payment_reference }}</dd>
                        @endif
                        @if ($invoice->payment_note)
                            <dt>Payment note</dt>
                            <dd style="white-space: pre-line;">{{ $invoice->payment_note }}</dd>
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
                                        · {{ $order->domain ? $order->domain.' · ' : '' }}@if (! empty($order->meta['subdomain']))free subdomain · @endif monthly
                                    @elseif ($order->type === 'addon')
                                        · one-time extra
                                    @else
                                        · {{ $order->meta['years'] ?? 1 }} year registration
                                    @endif
                                    · {{ $order->statusLabel() }}
                                </td>
                                <td class="num">${{ number_format((float) $order->amount, 2) }}</td>
                            </tr>
                        @empty
                            @forelse ($extraItems as $item)
                                <tr>
                                    <td class="cell-title">{{ $item['description'] ?? 'Item' }}</td>
                                    <td class="muted" style="font-size: 14px;">Service</td>
                                    <td class="num">${{ number_format((float) ($item['amount'] ?? 0), 2) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="3" class="muted">No items on this invoice.</td>
                                </tr>
                            @endforelse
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

                @if ((float) $invoice->tax_amount > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">{{ $invoice->tax_label ?: 'Tax' }}@if ((float) $invoice->tax_rate > 0) ({{ rtrim(rtrim(number_format((float) $invoice->tax_rate, 2, '.', ''), '0'), '.') }}%)@endif</span>
                        <span class="mono">${{ number_format((float) $invoice->tax_amount, 2) }}</span>
                    </div>
                @endif

                @if ((float) $invoice->credit_used > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">Account credit</span>
                        <span class="mono">-${{ number_format((float) $invoice->credit_used, 2) }}</span>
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

            @if ($invoice->credit_note_number)
                <p class="hint" style="margin-top: 16px;"><b>Credit note {{ $invoice->credit_note_number }}</b>{{ $invoice->credited_at ? ' issued on '.$invoice->credited_at->format('M j, Y') : '' }} for ${{ number_format((float) $invoice->amount, 2) }}. This invoice is cancelled and credited in full.</p>
            @endif

            <p class="hint" style="margin-top: 22px;">Questions about this invoice? Open a support ticket from your dashboard.</p>
        </div>

        @if (($openRefund ?? null) && $invoice->user_id === auth()->id())
            <div class="card no-print" style="max-width: 820px; margin-top: 22px;">
                <span class="eyebrow">Refund request</span>
                <p class="hint" style="margin-top: 8px;">You asked for a refund on {{ $openRefund->created_at->format('M j, Y') }}. Status: <b>{{ $openRefund->statusLabel() }}</b>. We reply by email.</p>
                @if ($openRefund->admin_note)
                    <p class="hint" style="margin-top: 8px;">Message from our team: {{ $openRefund->admin_note }}</p>
                @endif
                @if ($openRefund->isPending())
                    <form method="POST" action="{{ route('refunds.withdraw', $openRefund) }}" style="margin-top: 12px;">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">Withdraw request</button>
                    </form>
                @endif
            </div>
        @elseif ($canRefund ?? false)
            <div class="card no-print" style="max-width: 820px; margin-top: 22px;">
                <span class="eyebrow">Money-back promise</span>
                <p class="hint" style="margin-top: 8px;">Not happy? Ask for a full refund of ${{ number_format((float) $invoice->amount, 2) }} within 30 days of payment. Our team checks the request and sends the money back to your payment method.</p>
                <form method="POST" action="{{ route('refunds.store', $invoice) }}" style="margin-top: 12px;">
                    @csrf
                    <div class="field">
                        <label for="refund_reason">Why do you ask for a refund?</label>
                        <textarea id="refund_reason" name="reason" class="input" rows="2" maxlength="1000" required>{{ old('reason') }}</textarea>
                        @error('reason') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="form-actions" style="margin-top: 10px;">
                        <button type="submit" class="btn btn-outline btn-sm">Request a refund</button>
                    </div>
                </form>
            </div>
        @endif

        @if (auth()->user()->is_admin)
            @php
                $summaryLines = ['Invoice '.$invoice->number, 'Customer: '.($invoice->user->name ?? 'Deleted user').' ('.($invoice->user->email ?? 'no email').')', 'Status: '.$invoice->statusLabel(), 'Total: $'.number_format((float) $invoice->amount, 2)];
                foreach ($invoice->orders as $order) {
                    $summaryLines[] = '- '.$order->item_name.' ($'.number_format((float) $order->amount, 2).')';
                }
                $summaryText = implode("\n", $summaryLines);
            @endphp
            <div class="card no-print" style="max-width: 820px; margin-top: 22px;">
                <span class="eyebrow">Quick actions</span>
                <div class="form-actions" style="margin-top: 12px;">
                    @if ($invoice->status !== 'paid')
                        <form method="POST" action="{{ route('admin.invoices.paid', $invoice) }}" onsubmit="return confirm('Mark invoice {{ $invoice->number }} as paid? The customer gets an email and pending orders are activated.');">
                            @csrf
                            <button type="submit" class="btn btn-light btn-sm">Mark as paid</button>
                        </form>
                    @endif
                    @if ($invoice->status !== 'cancelled')
                        <form method="POST" action="{{ route('admin.invoices.email', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-sm">{{ $invoice->status === 'paid' ? 'Resend paid email' : 'Email invoice to customer' }}</button>
                        </form>
                    @endif
                    @if ($invoice->status === 'unpaid' && $invoice->polar_checkout_id)
                        <form method="POST" action="{{ route('admin.invoices.check-payment', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-outline btn-sm">Check payment at Polar</button>
                        </form>
                    @endif
                    @if ($invoice->status === 'paid' && $invoice->orders->where('status', 'pending')->isNotEmpty())
                        <form method="POST" action="{{ route('admin.invoices.retry', $invoice) }}">
                            @csrf
                            <button type="submit" class="btn btn-light btn-sm">Retry pending orders</button>
                        </form>
                    @endif
                    <button type="button" class="btn btn-outline btn-sm" data-copy-summary="{{ $summaryText }}">Copy summary</button>
                </div>
                <p class="hint" style="margin-top: 10px;">Mark as paid and email work right away. The customer gets an email for each action.</p>
            </div>
            <script>
                document.querySelectorAll('[data-copy-summary]').forEach(function (button) {
                    button.addEventListener('click', function () {
                        var text = button.getAttribute('data-copy-summary');
                        function done() {
                            var label = button.textContent;
                            button.textContent = 'Copied';
                            setTimeout(function () { button.textContent = label; }, 1500);
                        }
                        if (navigator.clipboard && navigator.clipboard.writeText) {
                            navigator.clipboard.writeText(text).then(done, function () {});
                        } else {
                            var area = document.createElement('textarea');
                            area.value = text;
                            document.body.appendChild(area);
                            area.select();
                            try { document.execCommand('copy'); done(); } catch (e) {}
                            document.body.removeChild(area);
                        }
                    });
                });
            </script>

            <form method="POST" action="{{ route('admin.invoices.payment', $invoice) }}" class="card no-print" style="max-width: 820px; margin-top: 22px;">
                @csrf
                <span class="eyebrow">Payment details</span>
                <p class="hint" style="margin-top: 8px;">The customer sees these details on this invoice. Set the invoice status to paid from Admin → Invoices.</p>
                <div class="form-grid" style="margin-top: 16px;">
                    <div class="field">
                        <label for="payment_method">Method</label>
                        <select id="payment_method" name="payment_method" class="select">
                            <option value="">— Not set —</option>
                            @foreach (\App\Models\Invoice::PAYMENT_METHODS as $value => $label)
                                <option value="{{ $value }}" @selected(old('payment_method', $invoice->payment_method) === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        @error('payment_method') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="payment_reference">Reference</label>
                        <input id="payment_reference" type="text" name="payment_reference" value="{{ old('payment_reference', $invoice->payment_reference) }}" class="input" maxlength="190" placeholder="Transaction ID or transfer note">
                        @error('payment_reference') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="payment_note">Note</label>
                        <textarea id="payment_note" name="payment_note" class="input" rows="3" maxlength="1000">{{ old('payment_note', $invoice->payment_note) }}</textarea>
                        @error('payment_note') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="form-actions" style="margin-top: 16px;">
                    <button type="submit" class="btn btn-outline btn-sm">Save payment details</button>
                </div>
            </form>

            <form method="POST" action="{{ route('admin.invoices.notes', $invoice) }}" class="card no-print" style="max-width: 820px; margin-top: 18px;">
                @csrf
                <span class="eyebrow">Invoice note</span>
                <p class="hint" style="margin-top: 8px;">The customer sees this note on the invoice.</p>
                <div class="field" style="margin-top: 14px;">
                    <label for="notes">Note</label>
                    <textarea id="notes" name="notes" class="input" rows="3" maxlength="2000" placeholder="Payment instructions or a short message for the customer">{{ old('notes', $invoice->notes) }}</textarea>
                    @error('notes') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="form-actions" style="margin-top: 14px;">
                    <button type="submit" class="btn btn-outline btn-sm">Save note</button>
                </div>
            </form>
        @endif
    </div>
</section>
@endsection
