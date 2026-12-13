@extends('layouts.app')

@section('title', 'Websites')

@section('content')
    <div class="panel">
        <h2>Add a website</h2>
        <form method="POST" action="{{ route('websites.store') }}">
            @csrf
            <div class="field">
                <label>
                    Domain name
                    <input type="text" name="domain" value="{{ old('domain') }}" placeholder="example.com" required>
                </label>
                <label style="max-width:150px">
                    PHP version
                    <select name="php_version">
                        @foreach ($phpVersions as $version)
                            <option value="{{ $version }}" @selected(old('php_version') === $version)>{{ $version }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn">Create website</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Apache serves the site on port 80. Each site gets its own Linux user and PHP-FPM pool.
                Files go to <code>/var/www/&lt;domain&gt;/public_html</code>. Point the DNS record to this server first.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Sites on this server</h2>
        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>PHP</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($websites as $website)
                <tr>
                    <td>
                        {{ $website->domain }}
                        @if ($website->https)
                            <span class="badge ok">HTTPS</span>
                        @endif
                        @if ($website->force_https)
                            <span class="badge ok">HTTPS only</span>
                        @endif
                        @if ($website->bandwidth_blocked_at)
                            <span class="badge off">bandwidth limit</span>
                        @endif
                        <div class="muted" style="font-size:12px">
                            {{ $website->document_root }} · {{ $website->system_user ?? 'shared user' }}
                        </div>
                    </td>
                    <td>
                        <form method="POST" action="{{ route('websites.php', $website) }}" class="inline">
                            @csrf
                            <select name="php_version" style="width:auto;padding:5px 8px;font-size:13px" onchange="this.form.submit()">
                                @foreach ($phpVersions as $version)
                                    <option value="{{ $version }}" @selected($website->php_version === $version)>{{ $version }}</option>
                                @endforeach
                            </select>
                        </form>
                    </td>
                    <td>
                        @if ($website->enabled)
                            <span class="badge ok">enabled</span>
                        @else
                            <span class="badge off">disabled</span>
                        @endif
                    </td>
                    <td>
                        <div class="row-actions">
                            <a class="btn ghost small" href="{{ route('files.browse', $website) }}">Files</a>
                            <a class="btn ghost small" href="{{ route('websites.logs', $website) }}">Logs</a>
                            <a class="btn ghost small" href="{{ route('websites.php-settings', $website) }}">PHP settings</a>
                            <a class="btn ghost small" href="{{ route('websites.tools', $website) }}">Rules</a>

                            <form method="POST" action="{{ route('websites.backup', $website) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn ghost small">Backup</button>
                            </form>

                            @if (! $website->https)
                                <form method="POST" action="{{ route('websites.secure', $website) }}" class="inline"
                                      onsubmit="return confirm('Request a Let\'s Encrypt certificate for {{ $website->domain }}? The domain must point to this server.');">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Enable HTTPS</button>
                                </form>
                            @endif

                            @if ($website->https)
                                <form method="POST" action="{{ route('websites.https-only', $website) }}" class="inline"
                                      @unless ($website->force_https) onsubmit="return confirm('Send every visitor of {{ $website->domain }} to HTTPS? A browser keeps HTTPS for one year after the first visit.');" @endunless>
                                    @csrf
                                    <button type="submit" class="btn ghost small">{{ $website->force_https ? 'Allow HTTP' : 'HTTPS only' }}</button>
                                </form>
                            @endif

                            @if ($website->staging_source_id)
                                <form method="POST" action="{{ route('websites.push', $website) }}" class="inline"
                                      onsubmit="return confirm('Copy the files of {{ $website->domain }} to the live site? A backup is made first.');">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Push to live</button>
                                    @if ($website->staging_database)
                                        <label style="display:inline-flex;align-items:center;gap:6px;font-size:12px;font-weight:500">
                                            <input type="checkbox" name="database" value="1" style="width:auto">
                                            database too
                                        </label>
                                    @endif
                                </form>
                            @endif

                            @if ($website->staging_source_id)
                                <div class="muted" style="font-size:12px;margin-top:2px">
                                    Staging copy
                                    @if ($website->staging_database)
                                        · database {{ $website->staging_database }}
                                    @endif
                                    @if ($website->last_push_at)
                                        · last push {{ $website->last_push_at->format('Y-m-d H:i') }}
                                    @endif
                                </div>
                            @endif

                            @if ($website->last_push_at)
                                <form method="POST" action="{{ route('websites.rollback', $website) }}" class="inline"
                                      onsubmit="return confirm('Undo the last push to {{ $website->domain }}? The saved files are put back.');">
                                    @csrf
                                    <button type="submit" class="btn danger small">Undo the push</button>
                                </form>
                            @endif

                            <form method="POST" action="{{ route('websites.staging', $website) }}" class="inline"
                                  onsubmit="return confirm('Copy {{ $website->domain }} to a new site?');">
                                @csrf
                                <input type="text" name="domain" placeholder="staging.{{ $website->domain }}"
                                       style="width:170px;padding:5px 8px;font-size:12px" required>
                                @if ($databases->isNotEmpty())
                                    <select name="database_id" style="width:auto;padding:5px 8px;font-size:12px"
                                            aria-label="Database to copy">
                                        <option value="">no database</option>
                                        @foreach ($databases as $database)
                                            <option value="{{ $database->id }}">+ database {{ $database->name }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="submit" class="btn ghost small">Copy</button>
                            </form>

                            <form method="POST" action="{{ route('websites.toggle', $website) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn ghost small">{{ $website->enabled ? 'Disable' : 'Enable' }}</button>
                            </form>

                            <form method="POST" action="{{ route('websites.destroy', $website) }}" class="inline"
                                  onsubmit="return confirm('Remove the Apache site for {{ $website->domain }}? Files are kept.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn danger small">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No websites yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
