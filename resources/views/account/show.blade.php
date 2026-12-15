@extends('layouts.app')

@section('title', 'Account')

@section('content')
    <div class="panel">
        <h2>Package</h2>

        @if ($package)
            <table>
                <tbody>
                <tr>
                    <td>Primary domain</td>
                    <td>{{ $user->domain }}</td>
                    <td>Package</td>
                    <td>{{ $package->name }}</td>
                </tr>
                <tr>
                    <td>Login</td>
                    <td>{{ $user->loginName() }}</td>
                    <td>Disk space</td>
                    <td>{{ number_format($package->disk_mb / 1024, 2) }} GB</td>
                </tr>
                <tr>
                    <td>Last sign-in</td>
                    <td>{{ $user->last_login_at?->format('Y-m-d H:i') ?? 'never' }}</td>
                    <td>From</td>
                    <td>{{ $user->last_login_ip ?? '-' }}</td>
                </tr>
                </tbody>
            </table>
        @else
            <p class="muted" style="font-size:13px;margin:0">
                No package is assigned to this login. An admin can add one in the admin panel.
            </p>
        @endif
    </div>

    @if ($user->isSystemUser())
        <div class="panel">
            <h2>Server login</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                You signed in as server user <strong>{{ $user->system_username }}</strong>. The panel uses the
                server password. Change it on the server with <code>passwd</code>.
                Last sign-in: {{ $user->last_login_at?->format('Y-m-d H:i') ?? 'never' }}.
            </p>
        </div>
    @else
        <div class="panel">
            <h2>Your details</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                The password proves that you own this login.
            </p>
            <form method="POST" action="{{ route('account.update') }}">
                @csrf
                <div class="field">
                    <label>
                        Name
                        <input type="text" name="name" value="{{ old('name', $user->name) }}" required maxlength="100">
                    </label>
                    <label>
                        Email
                        <input type="email" name="email" value="{{ old('email', $user->email) }}" required>
                    </label>
                    <label>
                        Current password
                        <input type="password" name="current_password" required autocomplete="current-password">
                    </label>
                    <button type="submit" class="btn">Save details</button>
                </div>
            </form>
        </div>

        <div class="panel">
            <h2>Password</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                @if ($user->password_changed_at)
                    Your password was changed on {{ $user->password_changed_at->format('Y-m-d H:i') }}.
                @else
                    Change the password that you received when the account was made.
                @endif
            </p>
            <a class="btn ghost small" href="{{ route('password.change') }}">Change the password</a>
        </div>
    @endif

    <div class="panel">
        <h2>Activity and API</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            See the changes on this login. A script can use an API token to work with your
            sites and mailboxes.
        </p>
        <div class="row-actions">
            <a class="btn ghost small" href="{{ route('account.activity') }}">Activity log</a>
            <a class="btn ghost small" href="{{ route('api-tokens.index') }}">API tokens</a>
        </div>
    </div>

    @if ($user->isReseller())
        <div class="panel">
            <h2>Reseller</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                You manage {{ $user->subAccounts()->count() }} of {{ $user->reseller_max_accounts }} accounts.
                Disk budget: {{ number_format($user->resellerDiskUsedMb() / 1024, 1) }} of
                {{ number_format($user->reseller_disk_mb / 1024, 0) }} GB used.
                Bandwidth budget: {{ number_format($user->resellerBandwidthUsedMb() / 1024, 0) }} of
                {{ number_format($user->reseller_bandwidth_mb / 1024, 0) }} GB used.
            </p>
            <a class="btn ghost small" href="{{ route('reseller.index') }}">Open reseller accounts</a>
        </div>
    @endif

    @if ($package)
        <div class="panel" id="usage">
            <h2>Limits</h2>
            <table>
                <thead>
                <tr>
                    <th>Resource</th>
                    <th>Used</th>
                    <th>Allowed</th>
                    <th style="width:32%">Use</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($usage as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td>{{ $item['used'] }}</td>
                        <td>{{ $item['limit'] }}</td>
                        <td>
                            <div class="bar"><span style="width: {{ $item['percent'] }}%"></span></div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="muted" style="font-size:12px;padding:8px 10px 0">
                The package sets these limits. Disk use and bandwidth come from the
                server. The FTP, database and domain counts are live.
            </p>
        </div>
    @endif

    <div class="panel" id="history">
        <h2>Usage history (last 30 days)</h2>
        @if ($history->isEmpty())
            <p class="muted" style="font-size:14px;margin:0">
                No usage row is stored yet. The server stores one row each day.
            </p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Day</th>
                    <th>Disk</th>
                    <th>Bandwidth</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($history as $row)
                    <tr>
                        <td>{{ $row->day->format('Y-m-d') }}</td>
                        <td>{{ number_format($row->disk_mb / 1024, 2) }} GB</td>
                        <td>{{ number_format($row->bandwidth_mb / 1024, 2) }} GB</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="muted" style="font-size:12px;padding:8px 10px 0">
                The row of a day is written near the end of that day.
            </p>
        @endif
    </div>
@endsection
