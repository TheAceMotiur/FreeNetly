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

    @unless ($admin)
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            New here? Open the <a href="{{ route($routePrefix.'.wizard') }}">Database Wizard</a> for a short guide.
        </p>
    @endunless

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
                            <form method="POST" action="{{ route($routePrefix.'.backup', $database) }}" class="inline"
                                  onsubmit="return confirm('Back up database {{ $database->name }}? This saves one file on the server.');">
                                @csrf
                                <button type="submit" class="btn ghost small">Backup</button>
                            </form>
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

    <div class="panel">
        <h2>Database backups</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            A database backup is one file with the tables and data of one database.
            Restore writes that file over the current data of that database.
            A site backup holds only the files of a website. It does not hold databases.
            Database backups are kept for {{ (int) \App\Models\BackupSchedule::current()->keep_days }} day(s)
            like site backups. You can copy a backup off-site so a disk failure does not lose it.
        </p>

        <table>
            <thead>
            <tr>
                <th>Database</th>
                <th>File</th>
                <th>Size</th>
                <th>Created</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($backups as $backup)
                <tr>
                    <td data-label="Database">{{ $backup->database?->name ?? '—' }}</td>
                    <td style="word-break:break-all" data-label="File">
                        {{ $backup->filename }}
                        @if ($backup->offsite_at)
                            <span class="badge ok">off-site</span>
                        @else
                            <span class="badge off">local only</span>
                        @endif
                    </td>
                    <td class="muted" data-label="Size">{{ \App\Services\SystemInfo::formatBytes((int) $backup->size) }}</td>
                    <td class="muted" data-label="Created">{{ $backup->created_at?->format('Y-m-d H:i') }}</td>
                    <td style="text-align:right" data-label="">
                        <div class="row-actions">
                            <a class="btn ghost small" href="{{ route($routePrefix.'.backup.download', $backup) }}">Download</a>
                            <form method="POST" action="{{ route($routePrefix.'.backup.offsite', $backup) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn ghost small">Copy off-site</button>
                            </form>
                            <form method="POST" action="{{ route($routePrefix.'.backup.restore', $backup) }}" class="inline"
                                  onsubmit="return confirm('Restore database {{ $backup->database?->name }} from {{ $backup->filename }}? The current tables and data of that database are overwritten.');">
                                @csrf
                                <button type="submit" class="btn ghost small">Restore</button>
                            </form>
                            <form method="POST" action="{{ route($routePrefix.'.backup.destroy', $backup) }}" class="inline"
                                  onsubmit="return confirm('Delete database backup {{ $backup->filename }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn danger small">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No database backups yet. Press Backup next to a database.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
