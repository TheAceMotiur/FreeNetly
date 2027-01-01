<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>FreeNetly staff digest</h2>

    <p>Work that needs a person, from {{ $data['since']->format('M j, H:i') }} to {{ $data['until']->format('M j, H:i') }}.</p>

    <h3>New tickets ({{ count($data['tickets']) }})</h3>
    @forelse ($data['tickets'] as $ticket)
        <p>#{{ $ticket->id }} — {{ $ticket->subject }} — {{ $ticket->user->name ?? 'customer' }} ({{ $ticket->user->email ?? 'no email' }}) — <a href="{{ route('admin.tickets.show', $ticket) }}">Open ticket</a></p>
    @empty
        <p>None.</p>
    @endforelse

    <h3>New paid orders ({{ count($data['orders']) }})</h3>
    @forelse ($data['orders'] as $order)
        <p>#{{ $order->id }} — {{ $order->item_name }} — ${{ number_format((float) $order->amount, 2) }} — {{ $order->user->name ?? 'customer' }} — <a href="{{ route('admin.orders.index', ['q' => (string) $order->id]) }}">Open order</a></p>
    @empty
        <p>None.</p>
    @endforelse

    <h3>Stuck payments ({{ count($data['stuck']) }})</h3>
    @forelse ($data['stuck'] as $invoice)
        <p>{{ $invoice->number }} — paid but orders still pending — {{ $invoice->user->name ?? 'customer' }} — <a href="{{ route('invoices.show', $invoice) }}">Open invoice</a></p>
    @empty
        <p>None.</p>
    @endforelse

    <h3>Refund and cancel requests ({{ count($data['refunds']) }})</h3>
    @forelse ($data['refunds'] as $refund)
        <p>#{{ $refund->id }} — {{ $refund->typeLabel() }} — {{ $refund->user->name ?? 'customer' }} — <a href="{{ route('admin.refunds.index') }}">Open refund requests</a></p>
    @empty
        <p>None.</p>
    @endforelse

    <h3>Open domain transfers ({{ count($data['transfers']) }})</h3>
    @forelse ($data['transfers'] as $transfer)
        <p>{{ $transfer->domain_name }} — transfer {{ $transfer->type === 'out' ? 'out' : 'in' }} — {{ $transfer->statusLabel() }} — <a href="{{ route('admin.transfers.index') }}">Open transfers</a></p>
    @empty
        <p>None.</p>
    @endforelse

    <p>— FreeNetly</p>
</body>
</html>
