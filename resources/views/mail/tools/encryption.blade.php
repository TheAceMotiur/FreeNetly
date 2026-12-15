@extends($layout)

@section('title', 'Encryption')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'encryption'])

    <div class="panel">
        <h2>Encryption</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            This server encrypts the connection of the mail programs with TLS. The password
            never travels in clear text. Mail between two servers uses TLS when the other
            server offers it.
        </p>

        <table>
            <tbody>
            <tr>
                <td>IMAP</td>
                <td><code>mail.your-domain</code>, port 993, SSL/TLS</td>
            </tr>
            <tr>
                <td>POP3</td>
                <td><code>mail.your-domain</code>, port 995, SSL/TLS</td>
            </tr>
            <tr>
                <td>SMTP submission</td>
                <td><code>mail.your-domain</code>, port 587, STARTTLS, login required</td>
            </tr>
            <tr>
                <td>Webmail</td>
                <td>Roundcube on this server, sign-in with the mailbox password</td>
            </tr>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>DKIM signing</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            DKIM adds a signed key to each message, so the receiver can check that the message
            is real and was not changed.
        </p>

        <table class="mail-table">
            <thead>
                <tr>
                    <th>Domain</th>
                    <th>DKIM key</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                <tr>
                    <td data-label="Domain">{{ $row['domain'] }}</td>
                    <td data-label="DKIM key">
                        <span class="badge {{ $row['dkim'] ? 'ok' : 'off' }}">{{ $row['dkim'] ? 'published' : 'not set' }}</span>
                    </td>
                    <td style="text-align:right">
                        @if ($adminPanel && ! $row['dkim'])
                            <form method="POST" action="{{ route('admin.mail-delivery.dkim') }}" class="inline">
                                @csrf
                                <input type="hidden" name="domain" value="{{ $row['domain'] }}">
                                <button type="submit" class="btn small">Make DKIM key</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="muted mail-empty">Add a website first. Encryption needs a domain.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
