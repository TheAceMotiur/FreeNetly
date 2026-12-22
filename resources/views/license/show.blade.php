@extends($adminPanel ? 'layouts.whm' : 'layouts.app')

@section('title', 'License')

@section('content')
    @php
        $allowed = $state['allowed'];
        $status = $state['status'];
        $expires = ! empty($status['expires_at']) ? \Illuminate\Support\Carbon::parse($status['expires_at'])->toDayDateTimeString() : null;
        $checked = ! empty($status['checked_at']) ? \Illuminate\Support\Carbon::parse($status['checked_at'])->diffForHumans() : 'Never';
        $hasKey = $licenseKey !== '';
        $trial = $state['trial'] ?? ['enabled' => false, 'active' => false, 'expired' => false, 'days' => 0, 'days_left' => 0, 'started_at' => null, 'ends_label' => null];
        $onTrial = $allowed && ! $hasKey && $trial['active'];
        $badge = $allowed ? 'ok' : 'off';
        $label = $allowed ? ($onTrial ? 'Trial' : ($state['warning'] ? 'Active (offline)' : 'Active')) : 'Locked';
    @endphp

    @if ($state['warning'])
        <div class="notice">{{ $state['warning'] }}</div>
    @endif

    @if (! $state['required'])
        <div class="notice">
            The license check is off on this server (PANEL_LICENSE_REQUIRED=false). You can still save a license key here.
        </div>
    @endif

    <div class="cards">
        <div class="card">
            <div class="label">Status</div>
            <div class="value"><span class="badge {{ $badge }}">{{ $label }}</span></div>
            <div class="sub">
                @if ($onTrial)
                    The {{ $trial['days'] }}-day trial is active. It ends on {{ $trial['ends_label'] }} ({{ $trial['days_left'] }} {{ $trial['days_left'] === 1 ? 'day' : 'days' }} left).
                @elseif ($allowed)
                    This server IP is allowed to use the panel.
                @else
                    {{ $state['message'] }}
                @endif
            </div>
        </div>
        <div class="card">
            <div class="label">Plan</div>
            <div class="value">{{ $status['plan'] ?: '—' }}</div>
            <div class="sub">
                @if ($status['max_ips'])
                    Up to {{ $status['max_ips'] }} server {{ $status['max_ips'] === 1 ? 'IP' : 'IPs' }}
                @else
                    No plan data yet
                @endif
            </div>
        </div>
        <div class="card">
            <div class="label">Expires</div>
            <div class="value">{{ $expires ?: ($status['valid'] ? 'Never (lifetime)' : '—') }}</div>
            <div class="sub">Last check: {{ $checked }}</div>
        </div>
        <div class="card">
            <div class="label">This server IP</div>
            <div class="value"><code>{{ $serverIp }}</code></div>
            <div class="sub">The license binds to this address.</div>
        </div>
    </div>

    <div class="panel">
        <h2>License details</h2>
        <table>
            <tbody>
                <tr>
                    <th style="width:190px">License key</th>
                    <td>
                        @if ($hasKey)
                            <code>{{ $licenseKey }}</code>
                        @else
                            <span class="muted">No key saved</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>Billing server</th>
                    <td>
                        @if ($billingUrl !== '')
                            <code>{{ $billingUrl }}</code>
                        @else
                            <span class="muted">Not set</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>Trial</th>
                    <td>
                        @if ($trial['enabled'] && $trial['started_at'])
                            Started {{ \Illuminate\Support\Carbon::parse($trial['started_at'])->toDayDateTimeString() }}
                            · ends {{ $trial['ends_label'] }}
                            @if ($trial['expired'])
                                <span class="badge off">ended</span>
                            @endif
                        @else
                            <span class="muted">{{ $trial['enabled'] ? 'Not started' : 'Off' }}</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>API access</th>
                    <td>
                        @if ($canUseApi)
                            <span class="badge ok">Included</span>
                        @else
                            <span class="muted">Pro plan only</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>Reseller system (sell hosting)</th>
                    <td>
                        @if ($canUseReseller)
                            <span class="badge ok">Included</span>
                        @else
                            <span class="muted">Pro plan only</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <th>Activated IPs</th>
                    <td>
                        @forelse ($status['activated_ips'] as $ip)
                            <code>{{ $ip }}</code>@if (! $loop->last), @endif
                        @empty
                            <span class="muted">None</span>
                        @endforelse
                    </td>
                </tr>
                @if (! $status['reachable'] && $status['error'])
                    <tr>
                        <th>Last error</th>
                        <td><code>{{ \Illuminate\Support\Str::limit($status['error'], 200) }}</code></td>
                    </tr>
                @endif
            </tbody>
        </table>

        <div class="row-actions" style="justify-content:flex-start;margin:12px 0">
            <form method="POST" action="{{ route('license.check') }}" class="inline">
                @csrf
                <button type="submit" class="btn ghost small">Check now</button>
            </form>
            @if ($manageUrl)
                <a class="btn ghost small" href="{{ $manageUrl }}" target="_blank" rel="noopener">Change server IP on the billing website</a>
            @endif
            @if ($pricingUrl)
                <a class="btn ghost small" href="{{ $pricingUrl }}" target="_blank" rel="noopener">Buy or renew a plan</a>
            @endif
        </div>
    </div>

    @if ($allowed && $hasKey && (! $canUseApi || ! $canUseReseller))
        <div class="notice">
            This plan is for your own server. Free plans cannot sell hosting, and API access and the reseller system need the Pro plan ($20/month or $216/year).
            @if ($pricingUrl)
                <a href="{{ $pricingUrl }}" target="_blank" rel="noopener">See the Pro plan</a>
            @endif
        </div>
    @endif

    <div class="panel">
        <h2>Activate a license</h2>
        <p class="muted" style="margin:0 0 12px">
            Buy a plan on the FreeNetly billing website, then paste the license key here.
            The panel sends this server IP (<code>{{ $serverIp }}</code>) to the billing app.
        </p>

        <form method="POST" action="{{ route('license.activate') }}">
            @csrf
            <div class="field">
                <label>
                    License key
                    <input type="text" name="license_key" value="{{ old('license_key', $licenseKey) }}" required
                           autocomplete="off" spellcheck="false" placeholder="FNET-XXXX-XXXX-XXXX-XXXX">
                </label>
            </div>
            <button type="submit" class="btn">Save and activate</button>
        </form>
    </div>
@endsection
