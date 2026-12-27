@extends('layouts.admin')

@section('title', 'Refund requests')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Refund and cancel requests.</h1>
        <p>A refund sends the money back through Polar when the invoice was paid with Polar, and adds a credit note. A cancel request stops the service.</p>
    </div>
</div>

<div class="actions" style="margin-bottom: 16px; flex-wrap: wrap;">
    <a href="{{ route('admin.refunds.index') }}" class="btn btn-sm {{ $status === null ? 'btn-light' : 'btn-outline' }}">All</a>
    @foreach (\App\Models\RefundRequest::STATUSES as $value)
        <a href="{{ route('admin.refunds.index', ['status' => $value]) }}" class="btn btn-sm {{ $status === $value ? 'btn-light' : 'btn-outline' }}">
            {{ ucfirst($value) }} ({{ (int) ($counts[$value] ?? 0) }})
        </a>
    @endforeach
</div>

@if ($requests->isEmpty())
    <div class="card empty">No refund or cancel requests in this view.</div>
@else
    @foreach ($requests as $refund)
        <div class="card" style="margin-bottom: 16px;">
            <div style="display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; align-items: flex-start;">
                <div>
                    <span class="eyebrow">Request #{{ $refund->id }} · {{ $refund->typeLabel() }}</span>
                    <div class="cell-title" style="margin-top: 8px;">
                        {{ $refund->user->name ?? 'Deleted user' }}
                        <span class="muted" style="font-weight: 400;">· {{ $refund->user->email ?? '' }}</span>
                    </div>
                    <div class="cell-sub" style="margin-top: 4px;">
                        @if ($refund->invoice)
                            Invoice {{ $refund->invoice->number }} · amount ${{ number_format((float) $refund->invoice->amount, 2) }} · paid {{ $refund->invoice->paid_at?->format('M j, Y') ?? '—' }}
                            · {{ $refund->invoice->statusLabel() }}
                        @elseif ($refund->order)
                            Order #{{ $refund->order->id }} · {{ $refund->order->item_name }}@if ($refund->order->domain) ({{ $refund->order->domain }})@endif · {{ $refund->order->statusLabel() }}
                        @endif
                    </div>
                    <p class="muted" style="font-size: 14px; margin-top: 10px; white-space: pre-line;">{{ $refund->reason }}</p>
                </div>
                <div style="text-align: right;">
                    <span class="badge badge-{{ $refund->status === 'pending' ? 'pending' : ($refund->status === 'approved' ? 'active' : 'cancelled') }}">{{ $refund->statusLabel() }}</span>
                    @if ($refund->amount !== null)
                        <div class="mono" style="margin-top: 8px;">${{ number_format((float) $refund->amount, 2) }}</div>
                    @endif
                    <div class="cell-sub" style="margin-top: 6px;">asked {{ $refund->created_at->format('M j, Y H:i') }}</div>
                </div>
            </div>

            @if ($refund->refund_reference || $refund->admin_note || $refund->processed_at)
                <div class="hint" style="margin-top: 12px;">
                    @if ($refund->refund_reference) Reference: <span class="mono">{{ $refund->refund_reference }}</span><br>@endif
                    @if ($refund->admin_note) Note to customer: {{ $refund->admin_note }}<br>@endif
                    @if ($refund->processed_at) Handled {{ $refund->processed_at->format('M j, Y H:i') }}@endif
                </div>
            @endif

            @if ($refund->isPending())
                <form method="POST" action="{{ route('admin.refunds.approve', $refund) }}" style="margin-top: 14px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    @csrf
                    <input type="text" name="admin_note" class="input" maxlength="1000" placeholder="Note to the customer (optional)" style="flex: 1; min-width: 220px;">
                    <button type="submit" class="btn btn-light btn-sm" onclick="return confirm('Approve request #{{ $refund->id }}? {{ $refund->type === 'refund' ? 'The money is refunded through Polar when possible and the invoice gets a credit note.' : 'The service is cancelled.' }}');">
                        {{ $refund->type === 'refund' ? 'Approve and refund' : 'Approve and cancel service' }}
                    </button>
                </form>
                <form method="POST" action="{{ route('admin.refunds.decline', $refund) }}" style="margin-top: 10px; display: flex; gap: 8px; flex-wrap: wrap; align-items: center;">
                    @csrf
                    <input type="text" name="admin_note" class="input" maxlength="1000" placeholder="Reason (shown to the customer)" style="flex: 1; min-width: 220px;">
                    <button type="submit" class="btn btn-outline btn-sm">Decline</button>
                </form>
            @endif
        </div>
    @endforeach

    {{ $requests->links('partials.pagination') }}
@endif
@endsection
