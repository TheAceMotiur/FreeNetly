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
                            <button type="submit" class="btn ghost small">Add MX, SPF and DMARC records</button>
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
        <h2>Webmail</h2>
        @if ($webmail !== '')
            <p style="margin:0">
                <a class="btn small" href="{{ $webmail }}" target="_blank" rel="noopener">Open webmail</a>
            </p>
        @else
            <p class="muted" style="font-size:14px;margin:0">
                No webmail is set. Install a webmail app on a site, then set
                <code>PANEL_WEBMAIL_URL</code> in the panel <code>.env</code> file.
                Users can read their mail with any mail app too: use the server name and
                port 993 for IMAP, and port 587 for SMTP.
            </p>
        @endif
    </div>
@endsection
