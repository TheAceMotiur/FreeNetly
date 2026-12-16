@extends($admin ? 'layouts.whm' : 'layouts.app')

@section('title', 'Remote Database')

@section('content')
    @include('databases._tabs', ['routePrefix' => $routePrefix])

    @if (session('remote_credentials'))
        @php($remote = session('remote_credentials'))
        <div class="flash ok">
            <strong>Remote access is ready.</strong> Copy the password now: it is shown only once.
            <div style="margin-top:8px">
                Server: <code>{{ $remote['server'] ?? $mysqlHost }}</code>
                (port <code>{{ $remote['port'] ?? $mysqlPort }}</code>)<br>
                Database: <code>{{ $remote['database'] }}</code><br>
                User: <code>{{ $remote['username'] }}</code><br>
                Host: <code>{{ $remote['host'] }}</code><br>
                Password: <code>{{ $remote['password'] }}</code>
            </div>
        </div>
    @endif

    <div class="panel">
        <h2>Connection details</h2>
        <p class="muted" style="font-size:13px;margin:0">
            Remote clients connect to the server address <code>{{ $mysqlHost }}</code> on TCP port
            <code>{{ $mysqlPort }}</code>. Use the database name, the user name and the password for the
            allowed host. The server must listen on port <code>{{ $mysqlPort }}</code> and the firewall
            must allow it. Ask the server administrator if the connection times out.
        </p>
    </div>

    <div class="panel">
        <h2>Allow a remote host</h2>

        @if ($databases->isEmpty())
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                No databases yet. Create one first on the <a href="{{ route($routePrefix.'.index') }}">Databases</a> page.
            </p>
        @else
            <form method="POST" action="{{ route($routePrefix.'.remote.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Database
                        <select name="database_id">
                            @foreach ($databases as $database)
                                <option value="{{ $database->id }}" @selected((int) old('database_id') === $database->id)>
                                    {{ $database->name }} ({{ $database->username }})
                                </option>
                            @endforeach
                        </select>
                    </label>
                    <label>
                        Remote host
                        <input type="text" name="host" value="{{ old('host') }}" placeholder="203.0.113.25" required>
                    </label>
                    <button type="submit" class="btn">Allow host</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 10px">
                    Type one IP address or host name. Letters, digits, dots and hyphens are allowed.
                    The panel makes a separate password for this host. Copy it when it appears: it is shown only once.
                </p>
                <label style="flex-direction:row;align-items:center;gap:8px;font-size:13px">
                    <input type="checkbox" name="confirm_wildcard" value="1" @checked(old('confirm_wildcard'))>
                    I understand: if I type <code>%</code>, every address can try to connect.
                </label>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Remote hosts</h2>
        <table>
            <thead>
            <tr>
                <th>Database</th>
                <th>User</th>
                <th>Host</th>
                <th>Added</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($remoteHosts as $remoteHost)
                <tr>
                    <td data-label="Database">{{ $remoteHost->database?->name ?? '—' }}</td>
                    <td class="muted" data-label="User">{{ $remoteHost->database?->username ?? '—' }}</td>
                    <td data-label="Host"><code>{{ $remoteHost->host }}</code></td>
                    <td class="muted" data-label="Added">{{ $remoteHost->created_at?->format('Y-m-d H:i') }}</td>
                    <td style="text-align:right" data-label="">
                        <form method="POST" action="{{ route($routePrefix.'.remote.destroy', $remoteHost) }}" class="inline"
                              onsubmit="return confirm('Remove remote access for {{ $remoteHost->host }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No remote hosts yet. Local access always works.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
