<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Invoice {{ $invoice->number }} is paid.</h2>

    <p>Hello {{ $invoice->user->name ?? 'there' }},</p>

    <p>We received your payment of ${{ number_format((float) $invoice->amount, 2) }}.</p>

    @if ($invoice->orders->isNotEmpty())
        <p>This invoice covers:</p>
        <ul>
            @foreach ($invoice->orders as $order)
                <li>{{ $order->item_name }} — ${{ number_format((float) $order->amount, 2) }}</li>
            @endforeach
        </ul>
    @endif

    <p>Paid on: {{ $invoice->paid_at?->format('M j, Y') ?? now()->format('M j, Y') }}</p>

    <p><a href="{{ route('invoices.index') }}">View your invoices</a></p>

    <p>— FreeNetly</p>
</body>
</html>
