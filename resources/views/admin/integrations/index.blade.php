@extends('layouts.admin')

@section('title', 'Integrations')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Integrations.</h1>
        <p>Connections to the FreeNetly control panel and the ResellerClub domain registrar.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">FreeNetly Control Panel</span>
            <h2 style="margin-top: 14px; font-size: 24px;">Hosting accounts</h2>
        </div>
        @if ($panel['ok'] === true)
            <span class="badge badge-active">Connected</span>
        @elseif ($panel['ok'] === false)
            <span class="badge badge-cancelled">Connection failed</span>
        @else
            <span class="badge badge-pending">Not configured</span>
        @endif
    </div>

    <dl class="kv">
        <dt>Panel URL</dt>
        <dd>{{ $panel['url'] !== '' ? $panel['url'] : '—' }}</dd>
        <dt>Status</dt>
        <dd class="muted">{{ $panel['message'] }}</dd>
        <dt>Env keys</dt>
        <dd class="mono muted">FREENETLY_URL, FREENETLY_TOKEN</dd>
    </dl>

    <p class="hint" style="margin-top: 14px;">
        When an admin sets a hosting order to active, OneNetly finds the FreeNetly account with the order's domain and resumes it. Cancelling the order suspends that account. Create the account in the FreeNetly admin panel (Accounts page, or <span class="mono">php artisan panel:account yourdomain.com</span>) before you activate the order.
    </p>

    @if ($panel['ok'] === true)
        @if (empty($accounts))
            <div class="empty" style="padding-bottom: 0;">The panel has no hosting accounts yet.</div>
        @else
            <div class="table-wrap" style="margin-top: 18px;">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Domain</th>
                            <th>Owner</th>
                            <th>Package</th>
                            <th>State</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($accounts as $account)
                            <tr>
                                <td class="num" style="font-size: 14px;">{{ $account['domain'] ?? '—' }}</td>
                                <td>
                                    <div class="cell-title">{{ $account['name'] ?? '—' }}</div>
                                    <div class="cell-sub">{{ $account['email'] ?? '' }}</div>
                                </td>
                                <td class="muted">{{ is_array($account['package'] ?? null) ? ($account['package']['name'] ?? '—') : ($account['package'] ?? '—') }}</td>
                                <td>
                                    @if (! empty($account['suspended_at']))
                                        <span class="badge badge-cancelled">Suspended</span>
                                    @else
                                        <span class="badge badge-active">Active</span>
                                    @endif
                                </td>
                                <td>
                                    @if (! empty($account['suspended_at']))
                                        <form method="POST" action="{{ route('admin.integrations.freenetly.resume', $account['id']) }}">
                                            @csrf
                                            <button type="submit" class="btn btn-outline btn-sm">Resume</button>
                                        </form>
                                    @else
                                        <form method="POST" action="{{ route('admin.integrations.freenetly.suspend', $account['id']) }}" onsubmit="return confirm('Suspend {{ $account['domain'] ?? 'this account' }} on the FreeNetly panel?');">
                                            @csrf
                                            <button type="submit" class="btn btn-danger btn-sm">Suspend</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif
</div>

<div class="card">
    <div style="display: flex; flex-wrap: wrap; gap: 14px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">ResellerClub</span>
            <h2 style="margin-top: 14px; font-size: 24px;">Domain registrar</h2>
        </div>
        @if ($registrar['configured'])
            <span class="badge badge-active">Configured · {{ $registrar['environment'] }}</span>
        @else
            <span class="badge badge-pending">Not configured</span>
        @endif
    </div>

    <dl class="kv">
        <dt>API base</dt>
        <dd class="mono muted">{{ $registrar['base_url'] }}</dd>
        <dt>Reseller ID</dt>
        <dd class="mono muted">{{ $registrar['reseller_id'] !== '' ? $registrar['reseller_id'] : '—' }}</dd>
        <dt>Nameservers</dt>
        <dd class="mono muted">{{ implode(', ', $registrar['nameservers']) }}</dd>
        <dt>Env keys</dt>
        <dd class="mono muted">RESELLERCLUB_RESELLER_ID, RESELLERCLUB_API_KEY, RESELLERCLUB_ENV, RESELLERCLUB_NS1, RESELLERCLUB_NS2</dd>
    </dl>

    <p class="hint" style="margin-top: 14px;">
        With ResellerClub connected, the domain search checks names at the registrar. When an admin sets a domain order to active, OneNetly creates the customer and contact at ResellerClub and registers the domain for the order's years. Use <span class="mono">sandbox</span> or <span class="mono">test</span> with demo credentials first, then <span class="mono">live</span>.
    </p>

    @if ($registrar['configured'])
        <form method="POST" action="{{ route('admin.integrations.resellerclub.test') }}" style="margin-top: 18px;">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Test connection</button>
        </form>
    @endif
</div>
@endsection
