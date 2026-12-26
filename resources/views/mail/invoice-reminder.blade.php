<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Invoice {{ $invoice->number }} waits for payment.</h2>

    <p>Hello {{ $invoice->user->name ?? 'there' }},</p>

    <p>This is a friendly reminder that invoice {{ $invoice->number }} is still unpaid.</p>

    <p>Amount due: <strong>${{ number_format((float) $invoice->amount, 2) }}</strong></p>

    @if ($invoice->due_date)
        <p>Due date: {{ $invoice->due_date->format('M j, Y') }}</p>
    @endif

    @if ($invoice->orders->isNotEmpty())
        <p>This invoice covers:</p>
        <ul>
            @foreach ($invoice->orders as $order)
                <li>{{ $order->item_name }} — ${{ number_format((float) $order->amount, 2) }}</li>
            @endforeach
        </ul>
    @endif

    <p><a href="{{ route('invoices.show', $invoice) }}">View invoice {{ $invoice->number }}</a></p>

    <p>If you already paid, please ignore this email.</p>

    <p>— OneNetly</p>
</body>
</html>
