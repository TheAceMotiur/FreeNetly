@extends('layouts.admin')

@section('title', 'Domain transfers')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Domain transfers.</h1>
        <p>Transfers in start when the invoice is paid. For a transfer out, add the transfer code from the registrar; the customer sees it on the dashboard.</p>
    </div>
</div>

<div class="actions" style="margin-bottom: 16px; flex-wrap: wrap;">
    <a href="{{ route('admin.transfers.index') }}" class="btn btn-sm {{ $type === null && $status === null ? 'btn-light' : 'btn-outline' }}">All</a>
    <a href="{{ route('admin.transfers.index', ['type' => 'in']) }}" class="btn btn-sm {{ $type === 'in' ? 'btn-light' : 'btn-outline' }}">Transfer in</a>
    <a href="{{ route('admin.transfers.index', ['type' => 'out']) }}" class="btn btn-sm {{ $type === 'out' ? 'btn-light' : 'btn-outline' }}">Transfer out</a>
    <span class="muted" style="font-size: 13px;">·</span>
    @foreach (\App\Models\DomainTransfer::STATUSES as $value)
        <a href="{{ route('admin.transfers.index', array_filter(['type' => $type, 'status' => $value])) }}" class="btn btn-sm {{ $status === $value ? 'btn-light' : 'btn-outline' }}">{{ ucfirst(str_replace('_', ' ', $value)) }} ({{ (int) ($counts[$value] ?? 0) }})</a>
    @endforeach
</div>

@if ($transfers->isEmpty())
    <div class="card empty">No domain transfers in this view.</div>
@else
    @foreach ($transfers as $transfer)
        <div class="card" style="margin-bottom: 16px;">
            <div style="display: flex; justify-content: space-between; gap: 12px; flex-wrap: wrap; align-items: flex-start;">
                <div>
                    <span class="eyebrow">Transfer #{{ $transfer->id }} · {{ $transfer->type === 'out' ? 'Transfer out' : 'Transfer in' }}</span>
                    <div class="cell-title mono" style="margin-top: 8px;">{{ $transfer->domain_name }}</div>
                    <div class="cell-sub" style="margin-top: 4px;">
                        {{ $transfer->user->name ?? 'Deleted user' }} · {{ $transfer->user->email ?? '' }}
                        @if ($transfer->order_id) · order #{{ $transfer->order_id }} @endif
                        @if ($transfer->registrar) · {{ $transfer->registrar }} @endif
                        @if ($transfer->registrar_order_id) · registrar order <span class="mono">{{ $transfer->registrar_order_id }}</span> @endif
                    </div>
                    @if ($transfer->message)
                        <p class="hint" style="margin-top: 8px; white-space: pre-line;">{{ $transfer->message }}</p>
                    @endif
                </div>
                <div style="text-align: right;">
                    <span class="badge badge-{{ in_array($transfer->status, ['completed', 'code_ready'], true) ? 'active' : (in_array($transfer->status, ['failed', 'cancelled'], true) ? 'cancelled' : 'pending') }}">{{ $transfer->statusLabel() }}</span>
                    @if ($transfer->auth_code)
                        <div class="hint" style="margin-top: 6px;">Transfer code saved</div>
                    @endif
                    <div class="cell-sub" style="margin-top: 6px;">asked {{ ($transfer->requested_at ?? $transfer->created_at)->format('M j, Y H:i') }}</div>
                </div>
            </div>

            @if ($transfer->isOpen())
                <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px; margin-top: 14px;">
                    <form method="POST" action="{{ route('admin.transfers.auth-code', $transfer) }}">
                        @csrf
                        <label class="eyebrow" for="auth_code_{{ $transfer->id }}">{{ $transfer->type === 'out' ? 'Transfer code shown to the customer' : 'Add or update transfer code' }}</label>
                        <div class="actions" style="margin-top: 8px;">
                            <input id="auth_code_{{ $transfer->id }}" type="text" name="auth_code" class="input" maxlength="100" required placeholder="{{ $transfer->type === 'out' ? 'EPP / auth code' : 'Auth code from the customer' }}" autocomplete="off">
                            <button type="submit" class="btn btn-outline btn-sm">Save code</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('admin.transfers.status', $transfer) }}">
                        @csrf
                        <label class="eyebrow" for="status_{{ $transfer->id }}">Set status</label>
                        <div class="actions" style="margin-top: 8px;">
                            <select id="status_{{ $transfer->id }}" name="status" class="select select-sm">
                                @foreach (['submitted' => 'Sent to registrar', 'in_progress' => 'In progress', 'code_ready' => 'Code ready', 'completed' => 'Completed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'] as $value => $label)
                                    <option value="{{ $value }}" @selected($transfer->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="message" class="input" maxlength="500" value="{{ $transfer->message }}" placeholder="Note for the status (optional)">
                            <button type="submit" class="btn btn-outline btn-sm">Save status</button>
                        </div>
                        @if ($transfer->type === 'out')
                            <p class="hint" style="margin-top: 6px;">Mark completed after the domain moved to the new registrar.</p>
                        @else
                            <p class="hint" style="margin-top: 6px;">Mark completed when the domain is in your account. The domain becomes active for the customer.</p>
                        @endif
                    </form>
                </div>
            @endif
        </div>
    @endforeach

    {{ $transfers->links('partials.pagination') }}
@endif
@endsection
