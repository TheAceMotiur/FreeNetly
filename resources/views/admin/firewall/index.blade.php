@extends('layouts.whm')

@section('title', 'Firewall and bans')

@section('content')
    @if ($error)
        <div class="flash err">{{ $error }}</div>
    @endif

    <div class="panel">
        <h2>Firewall</h2>

        @if (! $status['ufw'])
            <p class="muted" style="font-size:14px;margin:0">
                ufw is not installed. Run <code>install.sh</code> again to install it.
            </p>
        @else
            <div class="row-actions" style="justify-content:space-between;align-items:flex-start;gap:12px;flex-wrap:wrap">
                <div>
                    <strong style="font-size:16px">{{ $status['active'] ? 'On' : 'Off' }}</strong>
                    <div class="muted" style="font-size:13px;margin-top:4px">
                        @if ($status['active'])
                            Incoming traffic is blocked, except for the rules below.
                        @else
                            Every port is open. Turn the firewall on to close all ports except SSH, the panel and the mail ports.
                        @endif
                    </div>
                </div>

                @if ($status['active'])
                    <form method="POST" action="{{ route('admin.firewall.disable') }}" class="inline"
                          onsubmit="return confirm('Turn the firewall off? Every port becomes open.');">
                        @csrf
                        <button type="submit" class="btn danger small">Turn off</button>
                    </form>
                @else
                    <form method="POST" action="{{ route('admin.firewall.enable') }}" class="inline"
                          onsubmit="return confirm('Turn the firewall on? SSH (port {{ 22 }}), the panel ports and the mail ports stay open.');">
                        @csrf
                        <button type="submit" class="btn small">Turn on</button>
                    </form>
                @endif
            </div>

            <table style="margin-top:16px">
                <thead>
                <tr>
                    <th>Port</th>
                    <th>Action</th>
                    <th>From</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($status['rules'] as $rule)
                    <tr>
                        <td><code>{{ $rule['port'] }}</code></td>
                        <td><span class="badge {{ $rule['action'] === 'ALLOW' ? 'ok' : 'off' }}">{{ $rule['action'] }}</span></td>
                        <td class="muted">{{ $rule['from'] }}</td>
                        <td style="text-align:right">
                            <form method="POST" action="{{ route('admin.firewall.remove') }}" class="inline"
                                  onsubmit="return confirm('Remove the rule for {{ $rule['port'] }}?');">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="port" value="{{ $rule['port'] }}">
                                <button type="submit" class="btn danger small">Remove</button>
                            </form>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="muted">No rules yet.</td>
                    </tr>
                @endforelse
                </tbody>
            </table>

            <form method="POST" action="{{ route('admin.firewall.allow') }}" style="margin-top:14px">
                @csrf
                <div class="field">
                    <label>
                        Open a port
                        <input type="text" name="port" value="{{ old('port') }}" placeholder="8080/tcp" size="14" required>
                    </label>
                    <button type="submit" class="btn small">Allow</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0">
                    Use a number, a range with a protocol, or a protocol name:
                    <code>8080</code>, <code>8080/tcp</code>, <code>30000:30100/tcp</code>.
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Login bans</h2>

        @if (! $bans['installed'])
            <p class="muted" style="font-size:14px;margin:0">
                fail2ban is not installed. Run <code>install.sh</code> again to install it.
            </p>
        @else
            <p class="muted" style="font-size:14px;margin:0 0 14px">
                fail2ban reads the SSH log and blocks an address after 5 failed logins in 10 minutes.
                A ban lasts one hour.
            </p>

            @forelse ($bans['jails'] as $jail)
                <div style="padding:14px 0;border-top:1px solid rgba(255,255,255,.06)">
                    <strong>{{ $jail['name'] }}</strong>
                    <span class="muted" style="font-size:13px">
                        · {{ count($jail['banned']) }} banned
                    </span>

                    @if ($jail['banned'] !== [])
                        <table style="margin-top:10px">
                            <tbody>
                            @foreach ($jail['banned'] as $ip)
                                <tr>
                                    <td><code>{{ $ip }}</code></td>
                                    <td style="text-align:right">
                                        <form method="POST" action="{{ route('admin.firewall.unban') }}" class="inline">
                                            @csrf
                                            <input type="hidden" name="jail" value="{{ $jail['name'] }}">
                                            <input type="hidden" name="ip" value="{{ $ip }}">
                                            <button type="submit" class="btn ghost small">Unban</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    @endif

                    <form method="POST" action="{{ route('admin.firewall.ban') }}" style="margin-top:10px">
                        @csrf
                        <input type="hidden" name="jail" value="{{ $jail['name'] }}">
                        <div class="field">
                            <label>
                                Ban an address
                                <input type="text" name="ip" placeholder="203.0.113.10" size="18" required>
                            </label>
                            <button type="submit" class="btn danger small">Ban</button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="muted" style="font-size:14px;margin:0">No jails are running.</p>
            @endforelse
        @endif
    </div>

    <div class="panel">
        <h2>How it works</h2>
        <p class="muted" style="font-size:14px;margin:0">
            The firewall is <code>ufw</code>. The panel never closes the SSH port or its own ports.
            Do not ban your own address: you lose access to the server until an administrator
            removes the ban on the console. The panel does not block ports on its own.
        </p>
    </div>
@endsection
