@extends($admin ? 'layouts.whm' : 'layouts.app')

@section('title', 'Databases')

@section('content')
    @include('databases._tabs', ['routePrefix' => $routePrefix])

    @if (session('credentials'))
        @php($credentials = session('credentials'))
        <div class="flash ok">
            <strong>New database credentials.</strong> Copy them now: the password is shown only once.
            <div style="margin-top:8px">
                Database: <code>{{ $credentials['name'] }}</code><br>
                User: <code>{{ $credentials['username'] }}</code><br>
                Host: <code>{{ $credentials['host'] }}</code><br>
                Password: <code>{{ $credentials['password'] }}</code>
            </div>
        </div>
    @endif

    <div class="panel">
        <h2>Add a database</h2>
        <form method="POST" action="{{ route($routePrefix.'.store') }}">
            @csrf
            <div class="field">
                <label>
                    Database name
                    <input type="text" name="name" value="{{ old('name') }}" placeholder="mysite_db" required>
                </label>
                <button type="submit" class="btn">Create database</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Lowercase letters, numbers and underscores. The panel creates the database and a user
                named <code>&lt;name&gt;_u</code> with access to that database only.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Databases on this server</h2>
        <table>
            <thead>
            <tr>
                <th>Database</th>
                <th>User</th>
                @if ($admin)
                    <th>Owner</th>
                @endif
                <th>Size</th>
                <th>Created</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($databases as $database)
                <tr>
                    <td data-label="Database">{{ $database->name }}</td>
                    <td class="muted" data-label="User">{{ $database->username }}</td>
                    @if ($admin)
                        <td class="muted" data-label="Owner">{{ $database->user?->loginName() ?? '—' }}</td>
                    @endif
                    <td class="muted" data-label="Size">{{ \App\Services\SystemInfo::formatBytes((int) ($sizes[$database->id] ?? 0)) }}</td>
                    <td class="muted" data-label="Created">{{ $database->created_at?->format('Y-m-d H:i') }}</td>
                    <td style="text-align:right" data-label="">
                        <div class="row-actions">
                            <form method="POST" action="{{ route($routePrefix.'.password', $database) }}" class="inline"
                                  onsubmit="return confirm('Set a new password for {{ $database->username }}? Your site needs the new password in its config file.');">
                                @csrf
                                <button type="submit" class="btn ghost small">New password</button>
                            </form>
                            <form method="POST" action="{{ route($routePrefix.'.destroy', $database) }}" class="inline"
                                  onsubmit="return confirm('Drop database {{ $database->name }} and its user? All data in it is lost.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn danger small">Drop</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="{{ $admin ? 6 : 5 }}" class="muted">No databases yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <p class="muted" style="font-size:12px;padding:10px 10px 0">
            All databases: {{ \App\Services\SystemInfo::formatBytes($totalBytes ?? 0) }}.
        </p>
    </div>
@endsection
