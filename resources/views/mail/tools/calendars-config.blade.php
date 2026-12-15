@extends($layout)

@section('title', 'Calendars and Contacts Configuration')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'calendars-config'])

    <div class="panel">
        <h2>Calendars and Contacts Configuration</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Calendars and contacts are shared with every calendar program that speaks CalDAV
            and CardDAV, for example Thunderbird, the Apple calendar or a phone. Give each
            mailbox its own calendar password. The mail password is not used there.
        </p>

        @if ($davUrl === '')
            <p style="margin:0 0 12px">
                <span class="badge off">not installed</span>
                The calendar and contacts service is not installed yet.
            </p>

            @if ($adminPanel)
                <form method="POST" action="{{ route($prefix.'.calendars-config.install') }}">
                    @csrf
                    <button type="submit" class="btn">Install calendars and contacts</button>
                </form>
                <p class="muted" style="font-size:12px;margin:10px 0 0">
                    The panel installs the Radicale service and puts it on the web address
                    <code>/dav</code> of this server.
                </p>
            @else
                <p class="muted" style="font-size:13px;margin:0">Ask the server admin to install it on the admin panel.</p>
            @endif
        @else
            <table>
                <tbody>
                <tr>
                    <td>Calendar (CalDAV)</td>
                    <td><code>{{ $davUrl }}/<i>mailbox</i>/calendar/</code></td>
                </tr>
                <tr>
                    <td>Contacts (CardDAV)</td>
                    <td><code>{{ $davUrl }}/<i>mailbox</i>/contacts/</code></td>
                </tr>
                <tr>
                    <td>User name</td>
                    <td>The full mailbox address, for example <code>info@your-domain</code></td>
                </tr>
                <tr>
                    <td>Password</td>
                    <td>The calendar password you set below</td>
                </tr>
                </tbody>
            </table>
        @endif
    </div>

    @if ($davUrl !== '')
        <div class="panel">
            <h2>Calendar passwords</h2>
            @forelse ($mailboxes as $mailbox)
                <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                    <strong>{{ $mailbox->email }}</strong>
                    @if ($mailbox->dav_password !== null)
                        <span class="badge ok">password set</span>
                    @else
                        <span class="badge off">no password</span>
                    @endif

                    <form method="POST" action="{{ route($prefix.'.calendars-config.password', $mailbox) }}" class="field" style="margin-top:10px">
                        @csrf
                        <label>
                            {{ $mailbox->dav_password !== null ? 'New calendar password' : 'Calendar password' }}
                            <input type="password" name="password" minlength="12" maxlength="64" required
                                   autocomplete="new-password" placeholder="12 characters, letters and numbers">
                        </label>
                        <button type="submit" class="btn small">Save calendar password</button>
                    </form>
                </div>
            @empty
                <p class="muted" style="font-size:14px;margin:0">Add a mailbox first.</p>
            @endforelse
        </div>
    @endif
@endsection
