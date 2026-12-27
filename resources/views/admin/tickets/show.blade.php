@extends('layouts.admin')

@section('title', 'Ticket #'.$ticket->id)

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Ticket #{{ $ticket->id }}</span>
        <h1>{{ $ticket->subject }}</h1>
        <p>
            {{ $ticket->user->name ?? 'Deleted user' }} · {{ $ticket->user->email ?? '' }}
            <span class="badge badge-{{ $ticket->status === 'open' ? 'pending' : ($ticket->status === 'answered' ? 'active' : 'cancelled') }}" style="margin-left: 8px;">{{ $ticket->statusLabel() }}</span>
            <span class="badge" style="margin-left: 4px;">Priority: {{ $ticket->priority }}</span>
        </p>
    </div>
    <a href="{{ route('admin.tickets.index') }}" class="btn btn-outline btn-sm">Back to tickets</a>
</div>

<div style="max-width: 860px;">
    @foreach ($ticket->messages as $message)
        <div class="card" style="margin-bottom: 14px;">
            <div style="display: flex; justify-content: space-between; gap: 12px; align-items: baseline;">
                <span class="cell-title">
                    {{ $message->is_staff ? ($message->user->name ?? 'Staff').' (staff)' : ($message->user->name ?? 'Customer') }}
                </span>
                <span class="muted" style="font-size: 13px;">{{ $message->created_at->format('M j, Y H:i') }}</span>
            </div>
            <p style="margin-top: 12px; white-space: pre-line;">{{ $message->body }}</p>
            @if ($message->attachment_path)
                <p style="margin-top: 10px; font-size: 14px;">
                    <a href="{{ route('tickets.attachment', [$ticket, $message]) }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Download {{ $message->attachment_name }}</a>
                    <span class="muted">({{ number_format(($message->attachment_size ?? 0) / 1024, 0) }} KB)</span>
                </p>
            @endif
        </div>
    @endforeach

    <form method="POST" action="{{ route('admin.tickets.reply', $ticket) }}" class="card" style="margin-top: 20px;" enctype="multipart/form-data">
        @csrf
        <div class="field">
            <label for="body">Reply to the customer</label>
            <textarea id="body" name="body" class="input" rows="5" required maxlength="5000">{{ old('body') }}</textarea>
        </div>
        <div class="field" style="margin-top: 12px;">
            <label for="attachment">Attachment (optional)</label>
            <input id="attachment" type="file" name="attachment" class="input" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.zip,.doc,.docx">
            <p class="hint" style="margin-top: 6px;">Max 5 MB. The customer can download it from the ticket.</p>
        </div>
        <div class="form-actions" style="margin-top: 16px;">
            <button type="submit" class="btn btn-light">Send reply</button>
        </div>
        <p class="hint" style="margin-top: 12px;">The ticket moves to "answered" and the customer gets an email.</p>
    </form>

    <form method="POST" action="{{ route('admin.tickets.status', $ticket) }}" class="card" style="margin-top: 18px;">
        @csrf
        @method('PATCH')
        <div class="form-grid">
            <div class="field">
                <label for="status">Ticket status</label>
                <select id="status" name="status" class="select">
                    @foreach (['open', 'answered', 'closed'] as $option)
                        <option value="{{ $option }}" @selected($ticket->status === $option)>{{ ucfirst($option) }}</option>
                    @endforeach
                </select>
            </div>
        </div>
        <div class="form-actions" style="margin-top: 16px;">
            <button type="submit" class="btn btn-outline">Update status</button>
        </div>
    </form>
</div>
@endsection
