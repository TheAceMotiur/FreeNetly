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
                            {{ $message->is_staff ? 'OneNetly Support' : ($message->user->name ?? 'You') }}
                            @if ($message->is_staff)
                                <span class="badge badge-white" style="margin-left: 6px;">Staff</span>
                            @endif
                        </span>
                        <span class="muted" style="font-size: 13px;">{{ $message->created_at->format('M j, Y H:i') }}</span>
                    </div>
                    <p style="margin-top: 12px; white-space: pre-line;">{{ $message->body }}</p>
                </div>
            @endforeach

            @if ($ticket->status === 'closed')
                <div class="card empty">This ticket is closed. Open a new ticket if you need more help.</div>
            @else
                <form method="POST" action="{{ route('tickets.reply', $ticket) }}" class="card" style="margin-top: 20px;">
                    @csrf
                    <div class="field">
                        <label for="body">Add a reply</label>
                        <textarea id="body" name="body" class="input" rows="5" required maxlength="5000">{{ old('body') }}</textarea>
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
