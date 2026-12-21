@extends('layouts.whm')

@section('title', 'Mail delivery')

@section('content')
    <div class="panel">
        <h2>Public DNS</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Other mail servers read these records. A missing record sends your mail to the spam
            folder, and some servers refuse it. A change in DNS can take some hours to show.
        </p>

        @forelse ($domains as $domain)
            <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                <strong>{{ $domain['domain'] }}</strong>
                <table style="margin-top:10px">
                    <thead>
                    <tr>
                        <th>Record</th>
                        <th>State</th>
                        <th>Found</th>
                    </tr>
                    </thead>
                    <tbody>
                    @foreach ($domain['checks'] as $check)
                        <tr>
                            <td>{{ $check['name'] }}</td>
                            <td>
                                @if ($check['ok'])
                                    <span class="badge ok">ok</span>
                                @else
                                    <span class="badge off">missing</span>
                                @endif
                            </td>
                            <td class="muted" style="font-size:12px;word-break:break-all">
                                {{ $check['found'] }}
                                @if (! $check['ok'])
                                    <div style="margin-top:4px">{{ $check['hint'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>

                <div class="row-actions" style="margin-top:10px">
                    <form method="POST" action="{{ route('admin.mail-delivery.dkim') }}" class="inline"
                          onsubmit="return confirm('Make a DKIM key for {{ $domain['domain'] }}? The panel adds the record when it hosts the zone.');">
                        @csrf
                        <input type="hidden" name="domain" value="{{ $domain['domain'] }}">
                        <button type="submit" class="btn small">Make DKIM key</button>
                    </form>

                    @if (in_array($domain['domain'], $zones, true))
                        <form method="POST" action="{{ route('admin.mail-delivery.dns') }}" class="inline">
                            @csrf
                            <input type="hidden" name="domain" value="{{ $domain['domain'] }}">
                            <button type="submit" class="btn ghost small">Add mail DNS records</button>
                        </form>
                    @else
                        <span class="muted" style="font-size:12px">
                            This panel does not host the DNS zone. Add the records at your DNS provider.
                        </span>
                    @endif
                </div>
            </div>
        @empty
            <p class="muted" style="font-size:14px;margin:0">
                No mailbox exists yet. Add one on the E-mail page.
            </p>
        @endforelse
    </div>

    <div class="panel">
        <h2>Mail queue</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            A message stays here when it cannot be sent. Flush the queue to try again.
        </p>
        <pre style="max-height:320px;overflow:auto;font-size:12px;line-height:1.5">{{ $queue }}</pre>

        <div class="row-actions" style="margin-top:12px">
            <form method="POST" action="{{ route('admin.mail-delivery.flush') }}" class="inline">
                @csrf
                <button type="submit" class="btn small">Send the queue again</button>
            </form>

            <form method="POST" action="{{ route('admin.mail-delivery.clear') }}" class="inline"
                  onsubmit="return confirm('Remove every message in the mail queue? They will never be sent.');">
                @csrf
                <button type="submit" class="btn danger small">Remove all messages</button>
            </form>
        </div>
    </div>

    <div class="panel">
        <h2>Mail test</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Check the public DNS of a domain and the local mail ports. A test opens
            the ports on this server and reads the first line of the answer.
        </p>
        <form method="POST" action="{{ route('admin.mail-delivery.test') }}" class="field">
            @csrf
            <label style="max-width:320px">
                Domain
                <input type="text" name="domain" value="{{ session('mail_test')['domain'] ?? old('domain') }}" placeholder="example.com" required>
            </label>
            <button type="submit" class="btn small">Test mail</button>
        </form>

        @if (session('mail_test'))
            <table style="margin-top:12px">
                <thead>
                <tr>
                    <th>Check</th>
                    <th>State</th>
                    <th>Found</th>
                </tr>
                </thead>
                <tbody>
                @foreach (session('mail_test')['results'] as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td>
                            @if ($row['ok'])
                                <span class="badge ok">ok</span>
                            @else
                                <span class="badge off">failed</span>
                            @endif
                        </td>
                        <td class="muted" style="font-size:12px;word-break:break-all">
                            {{ $row['found'] }}
                            @if (! $row['ok'])
                                <div style="margin-top:4px">{{ $row['hint'] }}</div>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="panel" id="webmail">
        <h2>Webmail (Roundcube)</h2>
        @if ($webmail !== '')
            <p style="margin:0 0 12px">
                <a class="btn small" href="{{ $webmail }}" target="_blank" rel="noopener">Open Roundcube webmail</a>
            </p>
        @endif

        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Install Roundcube on this server, or point the panel to a webmail page
            that you host. The installer connects Roundcube to this server's IMAP and
            SMTP services. Users can also read their mail with any mail app.
        </p>

        <form method="POST" action="{{ route('admin.mail-delivery.webmail.install') }}" class="field"
              onsubmit="return confirm('Install Roundcube on this server? The installer installs the package and adds /webmail.');">
            @csrf
            <label style="max-width:320px">
                Server name for webmail
                <input type="text" name="host" value="{{ old('host', request()->getHost()) }}" placeholder="mail.example.com" required>
            </label>
            <button type="submit" class="btn small">Install Roundcube</button>
        </form>

        <form method="POST" action="{{ route('admin.mail-delivery.webmail.url') }}" class="field" style="margin-top:10px">
            @csrf
            <label style="max-width:420px">
                Webmail address
                <input type="text" name="url" value="{{ old('url', $webmail) }}" placeholder="https://mail.example.com/webmail">
            </label>
            <button type="submit" class="btn ghost small">Save webmail address</button>
        </form>

        <p class="muted" style="font-size:12px;margin:10px 0 0">
            Leave the address empty to hide the webmail link. Users can read their mail
            with any mail app too: use the server name and port 993 for IMAP, and port 587 for SMTP.
        </p>

        <form method="POST" action="{{ route('admin.mail-delivery.webmail.repair') }}" class="field" style="margin-top:12px"
              onsubmit="return confirm('Rewrite the Roundcube settings, the sign-on plugin and the Apache handler, then reload Apache?');">
            @csrf
            <button type="submit" class="btn small">Repair webmail</button>
        </form>
        <p class="muted" style="font-size:12px;margin:8px 0 0">
            Use Repair webmail if <code>/webmail</code> shows PHP code instead of the login page,
            or if the Webmail button does not sign the mailbox in. It shows the reason when the repair fails.
        </p>
    </div>
@endsection
