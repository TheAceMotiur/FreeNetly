<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>{{ $refundRequest->type === 'cancel' ? 'Your cancel request' : 'Your refund request' }} {{ $refundRequest->status === 'approved' ? 'is approved' : 'was declined' }}</h2>

    <p>Hello {{ $refundRequest->user->name ?? 'there' }},</p>

    @if ($refundRequest->type === 'refund' && $refundRequest->invoice)
        <p>Invoice: <strong>{{ $refundRequest->invoice->number }}</strong></p>
    @elseif ($refundRequest->order)
        <p>Service: <strong>{{ $refundRequest->order->item_name }}</strong>@if ($refundRequest->order->domain) ({{ $refundRequest->order->domain }})@endif</p>
    @endif

    @if ($refundRequest->status === 'approved')
        @if ($refundRequest->type === 'refund')
            <p>We approved your refund of <strong>${{ number_format((float) $refundRequest->amount, 2) }}</strong>.</p>

            @if ($refundRequest->refund_reference)
                <p>Reference: <span style="font-family: monospace;">{{ $refundRequest->refund_reference }}</span></p>
            @endif

            <p>The refund goes back to your original payment method. Your bank may take a few days to show it.</p>
        @else
            <p>We cancelled the service you asked us to stop. It no longer renews.</p>
        @endif
    @else
        <p>We could not approve your request.</p>
    @endif

    @if ($refundRequest->admin_note)
        <p><strong>Message from our team:</strong></p>
        <p style="white-space: pre-line;">{{ $refundRequest->admin_note }}</p>
    @endif

    <p><a href="{{ route('dashboard') }}">Open your dashboard</a></p>

    <p>— FreeNetly</p>
</body>
</html>
