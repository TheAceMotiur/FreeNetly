@extends($admin ? 'layouts.whm' : 'layouts.app')

@section('title', 'Remote Database')

@section('content')
    @include('databases._tabs', ['routePrefix' => $routePrefix])

    @if (session('remote_credentials'))
        @php($remote = session('remote_credentials'))
        <div class="flash ok">
            <strong>Remote access is ready.</strong> Copy the password now: it is shown only once.
            <div style="margin-top:8px">
                Database: <code>{{ $remote['database'] }}</code><br>
                User: <code>{{ $remote['username'] }}</code><br>
                Host: <code>{{ $remote['host'] }}</code><br>
                Password: <code>{{ $remote['password'] }}</code>
            </div>
        </div>
    @endif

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
                        <input type="text" name="host" value="{{ old('host') }}" placeholder="203.0.113.25 or %" required>
                    </label>
                    <button type="submit" class="btn">Allow host</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    Type one IP address or host name. Use <code>%</code> to allow every address.
                    The panel makes a separate password for this host. Copy it when it appears: it is shown only once.
                </p>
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
