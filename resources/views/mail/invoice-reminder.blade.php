<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    @if ($daysOverdue > 0)
        <h2>Invoice {{ $invoice->number }} is {{ $daysOverdue }} day{{ $daysOverdue === 1 ? '' : 's' }} overdue.</h2>
    @else
        <h2>Invoice {{ $invoice->number }} waits for payment.</h2>
    @endif

    <p>Hello {{ $invoice->user->name ?? 'there' }},</p>

    @if ($suspended)
        <p>Your hosting service linked to this invoice is suspended. Pay the invoice and the service is turned back on.</p>
    @elseif ($daysOverdue >= 7)
        <p>This is the final reminder. If the invoice is not paid soon, your service may be suspended.</p>
    @elseif ($daysOverdue >= 3)
        <p>Please pay now to keep your service active.</p>
    @elseif ($daysOverdue > 0)
        <p>Please pay this invoice soon.</p>
    @else
        <p>This is a friendly reminder that invoice {{ $invoice->number }} is still unpaid.</p>
    @endif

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

    <p><a href="{{ route('invoices.show', $invoice) }}">View and pay invoice {{ $invoice->number }}</a></p>

    <p>If you already paid, please ignore this email.</p>

    <p>— FreeNetly</p>
</body>
</html>
