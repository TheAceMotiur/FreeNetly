@extends($layout)

@section('title', 'BoxTrapper')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'boxtrapper'])

    <div class="panel">
        <h2>BoxTrapper</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            BoxTrapper stops spam from senders that you do not know. When it is on, mail from a
            sender that is not on the list goes to the <code>BoxTrapper</code> folder of the
            mailbox. Open that folder in webmail, read the mail, and add a good sender to the
            list below. The list takes e-mail addresses and whole domains, one on each line.
        </p>

        @forelse ($mailboxes as $mailbox)
            <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                <strong>{{ $mailbox->email }}</strong>
                @if ($mailbox->boxtrapper_enabled)
                    <span class="badge ok">on</span>
                @else
                    <span class="badge off">off</span>
                @endif

                <form method="POST" action="{{ route($prefix.'.boxtrapper.save', $mailbox) }}" style="margin-top:10px">
                    @csrf
                    <div class="field">
                        <label style="flex-direction:row;align-items:center;gap:8px">
                            <input type="checkbox" name="enabled" value="1" @checked($mailbox->boxtrapper_enabled)>
                            BoxTrapper is on
                        </label>
                        <label style="flex:1;min-width:260px">
                            Allowed senders (addresses or domains)
                            <textarea name="senders" rows="3" maxlength="5000"
                                      placeholder="friend@example.com&#10;newsletter.example">{{ old('senders', $mailbox->boxtrapper_senders) }}</textarea>
                        </label>
                        <button type="submit" class="btn small">Save BoxTrapper</button>
                    </div>
                </form>
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">Add a mailbox first.</p>
        @endforelse
    </div>
@endsection
