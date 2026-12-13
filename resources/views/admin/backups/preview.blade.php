@extends('layouts.whm')

@section('title', 'Backup content')

@section('content')
    @if ($error)
        <div class="flash err">{{ $error }}</div>
    @endif

    <div class="panel">
        <h2>{{ $backup->filename }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The panel read the list of the archive. It did not extract it and the live sites did not change.
        </p>

        @if ($listing)
            <table>
                <tbody>
                <tr>
                    <td>Files</td>
                    <td>{{ $listing['files'] }}</td>
                    <td>Entries</td>
                    <td>{{ $listing['entries'] }}</td>
                </tr>
                <tr>
                    <td>Websites</td>
                    <td colspan="3">
                        @forelse ($listing['domains'] as $domain)
                            <span class="badge ok">{{ $domain }}</span>
                        @empty
                            <span class="muted">none</span>
                        @endforelse
                    </td>
                </tr>
                <tr>
                    <td>Server data</td>
                    <td colspan="3">
                        @if ($listing['system'])
                            <span class="badge ok">mail, DNS, Apache, cron and the panel database</span>
                        @else
                            <span class="badge off">not in this file</span>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td>Databases</td>
                    <td colspan="3">
                        @forelse ($listing['databases'] as $name)
                            <form method="POST" action="{{ route('admin.backups.restore-db', $backup) }}" class="inline"
                                  onsubmit="return confirm('Write the database {{ $name }} from this backup over the current data?');">
                                @csrf
                                <input type="hidden" name="database" value="{{ $name }}">
                                <code>{{ $name }}</code>
                                <button type="submit" class="btn ghost small">Restore</button>
                            </form>
                        @empty
                            <span class="muted">none</span>
                        @endforelse
                    </td>
                </tr>
                </tbody>
            </table>

            <p class="muted" style="font-size:13px;padding:10px 10px 0">
                A full restore writes these websites and these databases over the current files and data.
                Use "Restore whole server" on the backups page to bring the mail, DNS and panel data back too.
                Make a new backup first if you are not sure.
            </p>
        @endif
    </div>

    <div class="panel">
        <h2>Restore one file</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Write the path from the site root, for example
            <code>example.com/public_html/index.php</code>. Only that file or folder comes
            back; the other files stay as they are.
        </p>
        <form method="POST" action="{{ route('admin.backups.restore-path', $backup) }}"
              onsubmit="return confirm('Put this path back from the backup? The current file is overwritten.');">
            @csrf
            <div class="field">
                <label style="flex:1">
                    Path in the archive
                    <input type="text" name="path" placeholder="example.com/public_html/index.php" required
                           pattern="[a-z0-9][a-z0-9.-]*/[A-Za-z0-9._/+-]+">
                </label>
                <button type="submit" class="btn">Restore the path</button>
            </div>
        </form>

        <p style="margin-top:14px">
            <a class="btn ghost small" href="{{ route('admin.backups.index') }}">Back to the backups</a>
        </p>
    </div>
@endsection
