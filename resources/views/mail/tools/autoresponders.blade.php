@extends($layout)

@section('title', 'Autoresponders')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'autoresponders'])

    <div class="panel">
        <h2>Autoresponders</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            An autoresponder sends an automatic reply to each message. Set the subject, the
            message and the last day. Turn it off when you are back.
        </p>

        @forelse ($mailboxes as $mailbox)
            <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                <strong>{{ $mailbox->email }}</strong>
                @if ($mailbox->autoresponder_enabled)
                    <span class="badge ok">on</span>
                @else
                    <span class="badge off">off</span>
                @endif
                @if ($mailbox->autoresponder_until)
                    <span class="muted" style="font-size:12px">until {{ $mailbox->autoresponder_until->format('Y-m-d') }}</span>
                @endif

                <form method="POST" action="{{ route($prefix.'.autoresponder', $mailbox) }}" style="margin-top:10px">
                    @csrf
                    <input type="hidden" name="return" value="autoresponders">
                    <div class="field">
                        <label style="flex-direction:row;align-items:center;gap:8px">
                            <input type="checkbox" name="enabled" value="1" @checked($mailbox->autoresponder_enabled)>
                            Autoresponder is on
                        </label>
                        <label>
                            Subject
                            <input type="text" name="subject" maxlength="190"
                                   value="{{ old('subject', $mailbox->autoresponder_subject) }}"
                                   placeholder="Out of office">
                        </label>
                        <label>
                            Message
                            <textarea name="body" rows="3" maxlength="2000">{{ old('body', $mailbox->autoresponder_body) }}</textarea>
                        </label>
                        <label>
                            Stop on (optional)
                            <input type="date" name="until" value="{{ $mailbox->autoresponder_until?->format('Y-m-d') }}">
                        </label>
                        <button type="submit" class="btn small">Save autoresponder</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">Add a mailbox first.</p>
        @endforelse
    </div>
@endsection
