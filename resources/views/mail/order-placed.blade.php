<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    @if ($admin)
        <h2>New order #{{ $order->id }}</h2>
        <p>Customer: {{ $order->user->name ?? 'Deleted user' }} ({{ $order->user->email ?? 'no email' }})</p>
    @else
        <h2>Thank you for your order, {{ $order->user->name ?? 'there' }}.</h2>
        <p>We received your order #{{ $order->id }}.</p>
    @endif

    <p>
        <strong>{{ $order->item_name }}</strong><br>
        Type: {{ ucfirst($order->type) }}<br>
        @if ($order->domain)
            Domain: {{ $order->domain }}@if (! empty($order->meta['subdomain'])) (free subdomain)@endif<br>
        @endif
        Amount: ${{ number_format((float) $order->amount, 2) }}<br>
        Status: {{ $order->statusLabel() }}
    </p>

    @if ($invoice)
        <p>
            Invoice: {{ $invoice->number }}<br>
            Amount due: ${{ number_format((float) $invoice->amount, 2) }}<br>
            @if ($invoice->due_date)
                Pay by: {{ $invoice->due_date->format('M j, Y') }}
            @endif
        </p>
    @endif

    @if ($admin)
        <p>Open the admin panel to confirm the order.</p>
    @else
        <p>Your order stays pending until our team confirms it. We will contact you about payment.</p>
        <p><a href="{{ route('dashboard') }}">Open your dashboard</a></p>
    @endif

    <p>— FreeNetly</p>
</body>
</html>
