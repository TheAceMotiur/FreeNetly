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
            @if ($ticket->status !== 'closed')
                @if ($ticket->first_responded_at)
                    <span class="badge badge-active" style="margin-left: 4px;">First reply {{ $ticket->first_responded_at->format('M j, H:i') }}</span>
                @elseif ($ticket->sla_due_at)
                    <span class="badge {{ $ticket->isSlaOverdue() ? 'badge-cancelled' : 'badge-pending' }}" style="margin-left: 4px;">{{ $ticket->isSlaOverdue() ? 'Reply overdue' : 'Reply due '.$ticket->sla_due_at->format('M j, H:i') }}</span>
                @endif
            @endif
        </p>
    </div>
    <a href="{{ route('admin.tickets.index') }}" class="btn btn-outline btn-sm">Back to tickets</a>
</div>

@if ($ticket->feedback)
    <div class="card" style="margin-bottom: 18px; max-width: 860px;">
        <span class="eyebrow">Customer rating</span>
        <p style="margin-top: 8px;"><b>{{ $ticket->feedback->rating }} / 5</b>@if ($ticket->feedback->comment) — {{ $ticket->feedback->comment }}@endif</p>
        <p class="hint" style="margin-top: 4px;">Sent {{ $ticket->feedback->created_at->format('M j, Y H:i') }}</p>
    </div>
@endif

<div style="max-width: 860px;">
    @foreach ($ticket->messages as $message)
        <div class="card" style="margin-bottom: 14px;">
            <div style="display: flex; justify-content: space-between; gap: 12px; align-items: baseline;">
                <span class="cell-title">
                    {{ $message->is_staff ? ($message->user->name ?? 'Staff').' (staff)' : ($message->user->name ?? 'Customer') }}
                    @if ($message->is_internal)
                        <span class="badge badge-white">Internal note</span>
                    @endif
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
        @if (($cannedReplies ?? collect())->isNotEmpty())
            <div class="field" style="margin-bottom: 12px;">
                <label for="canned_reply">Saved reply</label>
                <select id="canned_reply" class="select" onchange="if (this.value) { document.getElementById('body').value = this.value; this.value = ''; }">
                    <option value="">Insert a saved reply…</option>
                    @foreach ($cannedReplies as $reply)
                        <option value="{{ $reply->body }}">{{ $reply->title }}</option>
                    @endforeach
                </select>
            </div>
        @endif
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

    <form method="POST" action="{{ route('admin.tickets.note', $ticket) }}" class="card" style="margin-top: 18px;">
        @csrf
        <span class="eyebrow">Internal note</span>
        <p class="hint" style="margin-top: 6px;">Only the team can see this note. The customer gets no email.</p>
        <div class="field" style="margin-top: 12px;">
            <label for="note_body">Note</label>
            <textarea id="note_body" name="body" class="input" rows="3" required maxlength="5000" placeholder="Internal note for the team">{{ old('body') }}</textarea>
        </div>
        <div class="form-actions" style="margin-top: 12px;">
            <button type="submit" class="btn btn-outline btn-sm">Add internal note</button>
        </div>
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

    <div class="card" style="margin-top: 18px;">
        <span class="eyebrow">Saved replies</span>
        @if (($cannedReplies ?? collect())->isNotEmpty())
            <div style="margin-top: 12px;">
                @foreach ($cannedReplies as $reply)
                    <div style="display: flex; justify-content: space-between; gap: 10px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--border-soft);">
                        <div>
                            <div class="cell-title">{{ $reply->title }}</div>
                            <div class="cell-sub">{{ \Illuminate\Support\Str::limit($reply->body, 100) }}</div>
                        </div>
                        <form method="POST" action="{{ route('admin.canned-replies.destroy', $reply) }}" onsubmit="return confirm('Delete saved reply {{ $reply->title }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-outline btn-sm">Delete</button>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
        <form method="POST" action="{{ route('admin.canned-replies.store') }}" style="margin-top: 14px;">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="reply_title">Title</label>
                    <input id="reply_title" name="title" type="text" class="input" required maxlength="100" placeholder="e.g. Billing question received">
                </div>
                <div class="field full">
                    <label for="reply_body">Reply text</label>
                    <textarea id="reply_body" name="body" class="input" rows="3" required maxlength="5000"></textarea>
                </div>
            </div>
            <div class="form-actions" style="margin-top: 12px;">
                <button type="submit" class="btn btn-outline btn-sm">Save reply</button>
            </div>
        </form>
    </div>
</div>
@endsection
