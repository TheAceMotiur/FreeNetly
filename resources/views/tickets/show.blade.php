@extends('layouts.app')

@section('title', 'Ticket #'.$ticket->id)

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Ticket #{{ $ticket->id }}</span>
        <h1>{{ $ticket->subject }}</h1>
        <p>
            <span class="badge badge-{{ $ticket->status === 'open' ? 'pending' : ($ticket->status === 'answered' ? 'active' : 'cancelled') }}">{{ $ticket->statusLabel() }}</span>
            <span class="badge">Priority: {{ $ticket->priority }}</span>
            @if ($ticket->status !== 'closed')
                @if ($ticket->first_responded_at)
                    <span class="badge badge-active">Replied {{ $ticket->first_responded_at->format('M j, H:i') }}</span>
                @elseif ($ticket->sla_due_at)
                    <span class="badge {{ $ticket->isSlaOverdue() ? 'badge-cancelled' : 'badge-pending' }}">{{ $ticket->isSlaOverdue() ? 'Reply is late' : 'Reply due by '.$ticket->sla_due_at->format('M j, H:i') }}</span>
                @endif
            @endif
        </p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div style="max-width: 820px;">
            @foreach ($ticket->messages as $message)
                <div class="card" style="margin-bottom: 14px;">
                    <div style="display: flex; justify-content: space-between; gap: 12px; align-items: baseline;">
                        <span class="cell-title">
                            {{ $message->is_staff ? 'FreeNetly Support' : ($message->user->name ?? 'You') }}
                            @if ($message->is_staff)
                                <span class="badge badge-white" style="margin-left: 6px;">Staff</span>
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

            @if ($ticket->status === 'closed')
                <div class="card empty">This ticket is closed. Open a new ticket if you need more help.</div>

                <div class="card" style="margin-top: 14px;">
                    @if ($ticket->feedback)
                        <span class="eyebrow">Your rating</span>
                        <p style="margin-top: 8px;"><b>{{ $ticket->feedback->rating }} / 5</b></p>
                        @if ($ticket->feedback->comment)
                            <p class="muted" style="margin-top: 8px; white-space: pre-line;">{{ $ticket->feedback->comment }}</p>
                        @endif
                    @else
                        <span class="eyebrow">How did we do?</span>
                        <p class="hint" style="margin-top: 8px;">Rate the support you got on this ticket. Your answer goes to the team only.</p>
                        <form method="POST" action="{{ route('tickets.feedback', $ticket) }}" style="margin-top: 14px;">
                            @csrf
                            <div class="form-grid">
                                <div class="field">
                                    <label for="rating">Rating</label>
                                    <select id="rating" name="rating" class="select" required>
                                        @for ($i = 1; $i <= 5; $i++)
                                            <option value="{{ $i }}" @selected((string) old('rating') === (string) $i)>{{ $i }} — {{ [1 => 'Very bad', 2 => 'Bad', 3 => 'Okay', 4 => 'Good', 5 => 'Great'][$i] }}</option>
                                        @endfor
                                    </select>
                                    @error('rating') <p class="error-text">{{ $message }}</p> @enderror
                                </div>
                                <div class="field full">
                                    <label for="comment">Comment (optional)</label>
                                    <textarea id="comment" name="comment" class="input" rows="2" maxlength="1000">{{ old('comment') }}</textarea>
                                    @error('comment') <p class="error-text">{{ $message }}</p> @enderror
                                </div>
                            </div>
                            <div class="form-actions" style="margin-top: 12px;">
                                <button type="submit" class="btn btn-light btn-sm">Send rating</button>
                            </div>
                        </form>
                    @endif
                </div>
            @else
                <form method="POST" action="{{ route('tickets.reply', $ticket) }}" class="card" style="margin-top: 20px;" enctype="multipart/form-data">
                    @csrf
                    <div class="field">
                        <label for="body">Add a reply</label>
                        <textarea id="body" name="body" class="input" rows="5" required maxlength="5000">{{ old('body') }}</textarea>
                    </div>
                    <div class="field" style="margin-top: 12px;">
                        <label for="attachment">Attachment (optional)</label>
                        <input id="attachment" type="file" name="attachment" class="input" accept=".jpg,.jpeg,.png,.gif,.webp,.pdf,.txt,.zip,.doc,.docx">
                        <p class="hint" style="margin-top: 6px;">Max 5 MB. Add a picture, PDF, text file, ZIP or Word document.</p>
                    </div>
                    <div class="form-actions" style="margin-top: 16px;">
                        <button type="submit" class="btn btn-light">Send reply</button>
                        <a href="{{ route('tickets.index') }}" class="btn btn-outline">Back to tickets</a>
                    </div>
                </form>

                <form method="POST" action="{{ route('tickets.close', $ticket) }}" style="margin-top: 14px;" onsubmit="return confirm('Close ticket #{{ $ticket->id }}? You cannot reply after it is closed.');">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Close this ticket</button>
                </form>
            @endif
        </div>
    </div>
</section>
@endsection
