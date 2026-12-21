@extends($isAdminArea ? 'layouts.whm' : 'layouts.app')

@section('title', 'SSL / HTTPS')

@section('content')
    @php
        $prefix = $isAdminArea ? 'admin.ssl.' : 'ssl.';
    @endphp

    @if ($certError)
        <div class="flash err">The certificate list cannot be read: {{ $certError }}</div>
    @endif

    @if ($isAdminArea)
        <div class="panel">
            <h2>Panel certificate (user panel and WHM)</h2>

            @if (isset($panelError) && $panelError)
                <p class="muted" style="font-size:13px;margin:0">The panel certificate cannot be read: {{ $panelError }}</p>
            @elseif (isset($panelStatus) && $panelStatus['present'])
                <table>
                    <tbody>
                    <tr>
                        <td>Name on the certificate</td>
                        <td><code>{{ $panelStatus['subject'] ?: 'unknown' }}</code></td>
                        <td>Issued by</td>
                        <td><code>{{ $panelStatus['issuer'] ?: 'unknown' }}</code></td>
                    </tr>
                    <tr>
                        <td>Ends</td>
                        <td>{{ $panelStatus['until'] ?: 'unknown' }} ({{ $panelStatus['days'] }} days)</td>
                        <td>State</td>
                        <td>
                            @if ($panelStatus['self_signed'])
                                <span class="badge off">self-signed</span>
                            @else
                                <span class="badge ok">trusted</span>
                            @endif
                        </td>
                    </tr>
                    </tbody>
                </table>
                <p class="muted" style="font-size:13px;margin:10px 0 0">
                    Both panel ports use this certificate. Port 2083 is the user panel. Port 2087 is WHM.
                </p>
            @else
                <p class="muted" style="font-size:13px;margin:0">No panel certificate is found.</p>
            @endif

            <div class="row-actions" style="margin-top:12px">
                <a class="btn ghost small" href="{{ route('admin.certificate.index') }}">Panel certificate</a>
                <form method="POST" action="{{ route('admin.ssl.renew') }}" class="inline">
                    @csrf
                    <button type="submit" class="btn ghost small">Renew site certificates now</button>
                </form>
            </div>
        </div>
    @endif

    <div class="panel">
        <h2>Websites</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Let's Encrypt gives a free certificate when the domain points to this server and port 80 is open.
            The certificate renews by itself.
        </p>

        <table>
            <thead>
            <tr>
                <th>Site</th>
                <th>HTTPS</th>
                <th>Certificate</th>
                <th>Days left</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($websites as $website)
                @php
                    $cert = $certs[$website->domain] ?? null;
                @endphp
                <tr>
                    <td>
                        {{ $website->domain }}
                        @if ($isAdminArea && $website->user)
                            <div class="muted" style="font-size:12px">{{ $website->user->loginName() }}</div>
                        @endif
                    </td>
                    <td>
                        @if ($website->https)
                            <span class="badge ok">HTTPS on</span>
                        @else
                            <span class="badge off">HTTP only</span>
                        @endif
                        @if ($website->force_https)
                            <span class="badge ok">HTTPS only</span>
                        @endif
                    </td>
                    <td class="muted" style="font-size:12px;word-break:break-all">
                        @if ($cert && $cert['present'])
                            {{ $cert['file'] }}<br>
                            Ends {{ $cert['until'] ?: 'unknown' }}
                        @else
                            No certificate yet.
                        @endif
                    </td>
                    <td>
                        @if ($cert && $cert['present'])
                            @if ($cert['days'] < 7)
                                <span class="badge off">{{ $cert['days'] }} days</span>
                            @elseif ($cert['days'] < 21)
                                <span class="badge warn">{{ $cert['days'] }} days</span>
                            @else
                                <span class="badge ok">{{ $cert['days'] }} days</span>
                            @endif
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        <div class="row-actions">
                            @if (! $website->https)
                                <form method="POST" action="{{ route($prefix.'websites.secure', $website) }}" class="inline"
                                      onsubmit="return confirm('Request a Let\'s Encrypt certificate for {{ $website->domain }}? The domain must point to this server.');">
                                    @csrf
                                    <button type="submit" class="btn small">Enable HTTPS</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route($prefix.'websites.https-only', $website) }}" class="inline"
                                      @unless ($website->force_https) onsubmit="return confirm('Send every visitor of {{ $website->domain }} to HTTPS? A browser keeps HTTPS for one year after the first visit.');" @endunless>
                                    @csrf
                                    <button type="submit" class="btn ghost small">{{ $website->force_https ? 'Allow HTTP' : 'HTTPS only' }}</button>
                                </form>
                                <a class="btn ghost small" href="https://{{ $website->domain }}" target="_blank" rel="noopener">Open HTTPS &#8599;</a>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No websites yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Subdomains</h2>

        <table>
            <thead>
            <tr>
                <th>Subdomain</th>
                <th>HTTPS</th>
                <th>Certificate</th>
                <th>Days left</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subdomains as $subdomain)
                @php
                    $cert = $certs[$subdomain->domain] ?? null;
                @endphp
                <tr>
                    <td>
                        {{ $subdomain->domain }}
                        @if ($subdomain->website)
                            <div class="muted" style="font-size:12px">parent {{ $subdomain->website->domain }}</div>
                        @endif
                    </td>
                    <td>
                        @if ($subdomain->https)
                            <span class="badge ok">HTTPS on</span>
                        @else
                            <span class="badge off">HTTP only</span>
                        @endif
                    </td>
                    <td class="muted" style="font-size:12px;word-break:break-all">
                        @if ($cert && $cert['present'])
                            {{ $cert['file'] }}<br>
                            Ends {{ $cert['until'] ?: 'unknown' }}
                        @else
                            No certificate yet.
                        @endif
                    </td>
                    <td>
                        @if ($cert && $cert['present'])
                            @if ($cert['days'] < 7)
                                <span class="badge off">{{ $cert['days'] }} days</span>
                            @elseif ($cert['days'] < 21)
                                <span class="badge warn">{{ $cert['days'] }} days</span>
                            @else
                                <span class="badge ok">{{ $cert['days'] }} days</span>
                            @endif
                        @else
                            <span class="muted">—</span>
                        @endif
                    </td>
                    <td>
                        @if (! $subdomain->https)
                            <form method="POST" action="{{ route($prefix.'subdomains.secure', $subdomain) }}" class="inline"
                                  onsubmit="return confirm('Request a Let\'s Encrypt certificate for {{ $subdomain->domain }}? The domain must point to this server.');">
                                @csrf
                                <button type="submit" class="btn small">Enable HTTPS</button>
                            </form>
                        @else
                            <a class="btn ghost small" href="https://{{ $subdomain->domain }}" target="_blank" rel="noopener">Open HTTPS &#8599;</a>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No subdomains yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
