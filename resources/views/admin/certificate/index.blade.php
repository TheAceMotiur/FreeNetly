@extends('layouts.whm')

@section('title', 'Panel certificate')

@section('content')
    @if ($error)
        <div class="flash err">{{ $error }}</div>
    @endif

    <div class="panel">
        <h2>Current certificate</h2>

        @if (! $status['present'])
            <p class="muted" style="font-size:14px;margin:0">
                No certificate file is found. Run <code>install.sh</code> again.
            </p>
        @else
            <table>
                <tbody>
                <tr>
                    <td>Name on the certificate</td>
                    <td><code>{{ $status['subject'] ?: 'unknown' }}</code></td>
                    <td>Issued by</td>
                    <td><code>{{ $status['issuer'] ?: 'unknown' }}</code></td>
                </tr>
                <tr>
                    <td>Ends</td>
                    <td>{{ $status['until'] ?: 'unknown' }} ({{ $status['days'] }} days)</td>
                    <td>State</td>
                    <td>
                        @if ($status['self_signed'])
                            <span class="badge off">self-signed</span>
                        @else
                            <span class="badge ok">trusted</span>
                        @endif
                    </td>
                </tr>
                @if ($status['hostname'] !== '')
                    <tr>
                        <td>Let's Encrypt name</td>
                        <td colspan="3"><code>{{ $status['hostname'] }}</code> (renews by itself)</td>
                    </tr>
                @endif
                </tbody>
            </table>

            @if ($status['self_signed'])
                <p class="muted" style="font-size:13px;padding:8px 10px 0">
                    The browser shows a warning on ports 2083 and 2087. The certificate is not
                    from a trusted authority. Use one of the two ways below to replace it.
                </p>
            @endif
        @endif
    </div>

    <div class="panel">
        <h2>Site certificates</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Each site with HTTPS has its own certificate. The row shows the real days left in the
            file. The alert check warns at 21 days and at 7 days.
        </p>

        @if ($sitesError)
            <p class="muted" style="font-size:13px;margin:0">The list cannot be read: {{ $sitesError }}</p>
        @elseif ($siteCertificates === [])
            <p class="muted" style="font-size:13px;margin:0">No site uses HTTPS yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Site</th>
                    <th>Certificate</th>
                    <th>Ends</th>
                    <th>Days left</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($siteCertificates as $certificate)
                    <tr>
                        <td>{{ $certificate['domain'] }}</td>
                        <td style="word-break:break-all" class="muted">{{ $certificate['file'] ?: 'no file' }}</td>
                        <td class="muted">{{ $certificate['until'] ?: 'unknown' }}</td>
                        <td>
                            @if (! $certificate['present'])
                                <span class="badge off">cannot read</span>
                            @elseif ($certificate['days'] < 7)
                                <span class="badge off">{{ $certificate['days'] }} days</span>
                            @elseif ($certificate['days'] < 21)
                                <span class="badge warn">{{ $certificate['days'] }} days</span>
                            @else
                                <span class="badge ok">{{ $certificate['days'] }} days</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            <form method="POST" action="{{ route('admin.certificate.renew') }}" style="margin-top:14px">
                @csrf
                <button type="submit" class="btn">Renew now</button>
            </form>
            <p class="muted" style="font-size:12px;margin:8px 0 0">
                certbot renews by itself. This button runs the same command now.
            </p>
        @endif
    </div>

    <div class="panel">
        <h2>Ask Let's Encrypt</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Use a name that points to this server, for example <code>panel.example.com</code>.
            Port 80 must be open and the name must answer on this server. The certificate
            renews by itself and the panel keeps the new file.
        </p>
        <form method="POST" action="{{ route('admin.certificate.letsencrypt') }}">
            @csrf
            <div class="field">
                <label>
                    Panel name
                    <input type="text" name="hostname" value="{{ old('hostname') }}" placeholder="panel.example.com" required>
                </label>
                <label>
                    Your email
                    <input type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>
                </label>
                <button type="submit" class="btn">Get a trusted certificate</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Upload a certificate</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Paste the full certificate chain and the private key. The panel checks that they
            belong together before it uses them.
        </p>
        <form method="POST" action="{{ route('admin.certificate.store') }}">
            @csrf
            <label>
                Certificate (PEM)
                <textarea name="certificate" rows="5" required placeholder="-----BEGIN CERTIFICATE-----"></textarea>
            </label>
            <label>
                Private key (PEM)
                <textarea name="key" rows="5" required placeholder="-----BEGIN PRIVATE KEY-----"></textarea>
            </label>
            <button type="submit" class="btn">Install the certificate</button>
        </form>
    </div>

    <div class="panel">
        <h2>How it works</h2>
        <p class="muted" style="font-size:14px;margin:0">
            Both panel ports use the file <code>/etc/ssl/freenetly/panel.crt</code> and its key.
            The helper only accepts a pair that matches. When Let's Encrypt renews the
            certificate, a deploy hook copies the new files and Apache reloads.
        </p>
    </div>
@endsection
