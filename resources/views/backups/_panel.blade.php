@php($adminPanel = $prefix === 'admin.backups')

@if ($adminPanel && ! empty($schedule))
    <div class="panel">
        <h2>Backup plan</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            A full backup runs by itself at the time below. The panel checks the plan every five
            minutes. The restore test opens the newest full backup, imports every dump into a
            temporary database, then removes it. A test that never ran is a warning, a failed
            test is an alert.
        </p>

        <form method="POST" action="{{ route('admin.backups.schedule') }}">
            @csrf
            <div class="field">
                <label style="flex-direction:row;align-items:center;gap:8px">
                    <input type="checkbox" name="enabled" value="1" @checked($schedule->enabled)>
                    Automatic backups are on
                </label>
                <label>
                    How often
                    <select name="frequency">
                        @foreach (['hourly' => 'Every hour', 'daily' => 'Every day', 'weekly' => 'Every week'] as $value => $text)
                            <option value="{{ $value }}" @selected($schedule->frequency === $value)>{{ $text }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Hour (0-23)
                    <input type="number" name="hour" min="0" max="23" value="{{ $schedule->hour }}" required>
                </label>
                <label>
                    Minute (0-59)
                    <input type="number" name="minute" min="0" max="59" value="{{ $schedule->minute }}" required>
                </label>
                <label>
                    Keep files for (days)
                    <input type="number" name="keep_days" min="0" max="365" value="{{ $schedule->keep_days }}" required>
                </label>
                <button type="submit" class="btn">Save the plan</button>
            </div>
        </form>

        <table style="margin-top:14px">
            <tbody>
            <tr>
                <td>Next run</td>
                <td>{{ $schedule->enabled ? ($schedule->nextRunAt()?->format('Y-m-d H:i') ?? 'unknown') : 'turned off' }}</td>
                <td>Last run</td>
                <td>
                    {{ $schedule->last_run_at?->format('Y-m-d H:i') ?? 'never' }}
                    @if ($schedule->last_status === 'failed')
                        <span class="badge off">failed</span>
                    @elseif ($schedule->last_status === 'ok')
                        <span class="badge ok">done</span>
                    @endif
                </td>
            </tr>
            <tr>
                <td>Last restore test</td>
                <td>
                    {{ $schedule->drill_at?->format('Y-m-d H:i') ?? 'never' }}
                    @if ($schedule->drill_ok === false)
                        <span class="badge off">failed</span>
                    @elseif ($schedule->drill_ok)
                        <span class="badge ok">good</span>
                    @endif
                </td>
                <td>Result</td>
                <td class="muted" style="font-size:12px">{{ $schedule->drill_message ?: 'no test yet' }}</td>
            </tr>
            </tbody>
        </table>

        <form method="POST" action="{{ route('admin.backups.drill') }}" style="margin-top:12px">
            @csrf
            <button type="submit" class="btn ghost">Test a restore now</button>
        </form>
    </div>
@endif

<div class="panel">
    <h2>Create a backup</h2>
    <p class="muted" style="font-size:13px;margin:0 0 14px">
        A full backup holds all website files, all databases the panel made, and the server
        data: mail folders, DNS zones, Apache sites, per-site settings, cron files and the
        panel database. Backups are stored in <code>{{ $backupDir }}</code>. A check opens the
        archive and counts the files and the tables. It proves that a restore can work, and it
        does not touch the live sites. The panel checks the newest full backup every day at 03:40.
        Restore brings the sites and their databases back. Restore the whole server brings everything back.
    </p>
    <form method="POST" action="{{ route($prefix.'.store') }}"
          onsubmit="return confirm('Create a full backup now?');">
        @csrf
        <button type="submit" class="btn">Create full backup</button>
    </form>
</div>

<div class="panel">
    <h2>Backup files</h2>
    <table>
        <thead>
        <tr>
            <th>File</th>
            <th>Type</th>
            <th>Size</th>
            <th>Created</th>
            <th>Check</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($backups as $backup)
            <tr>
                <td style="word-break:break-all">{{ $backup->filename }}</td>
                <td>
                    @if ($backup->isFull())
                        <span class="badge ok">full</span>
                    @else
                        <span class="badge off">site: {{ $backup->website?->domain ?? 'removed' }}</span>
                    @endif
                </td>
                <td class="muted">{{ \App\Services\SystemInfo::formatBytes($backup->size) }}</td>
                <td class="muted">{{ $backup->created_at?->format('Y-m-d H:i') }}</td>
                <td>
                    @if ($backup->verified_at)
                        <span class="badge ok" title="Checked {{ $backup->verified_at->format('Y-m-d H:i') }}">checked</span>
                    @else
                        <span class="badge off">not checked</span>
                    @endif
                    @if ($backup->offsite_at)
                        <span class="badge ok" title="Copied off-site {{ $backup->offsite_at->format('Y-m-d H:i') }}">off-site</span>
                    @endif
                    @if ($backup->hasServerData())
                        <span class="badge ok" title="Holds mail, DNS, Apache, cron and the panel database">server data</span>
                    @endif
                </td>
                <td>
                    <div class="row-actions">
                        <a class="btn ghost small" href="{{ route($prefix.'.download', $backup) }}">Download</a>

                        @if ($adminPanel)
                            <a class="btn ghost small" href="{{ route('admin.backups.preview', $backup) }}">Preview</a>

                            <form method="POST" action="{{ route('admin.backups.offsite', $backup) }}" class="inline">
                                @csrf
                                <button type="submit" class="btn ghost small">Copy off-site</button>
                            </form>
                        @endif

                        <form method="POST" action="{{ route($prefix.'.verify', $backup) }}" class="inline"
                              onsubmit="return confirm('Check {{ $backup->filename }}? The panel opens the archive in a temporary folder. The live sites do not change.');">
                            @csrf
                            <button type="submit" class="btn ghost small">Check</button>
                        </form>

                        @if ($adminPanel || auth()->user()->isAdmin())
                            <form method="POST" action="{{ route($prefix.'.restore', $backup) }}" class="inline"
                                  onsubmit="return confirm('Restore {{ $backup->filename }}? Current site files and databases are overwritten. Mail, DNS and the panel database stay as they are.');">
                                @csrf
                                <button type="submit" class="btn ghost small">Restore</button>
                            </form>

                            @if ($backup->isFull() && $backup->hasServerData())
                                <form method="POST" action="{{ route('admin.backups.restore-server', $backup) }}" class="inline"
                                      onsubmit="return confirm('Restore the WHOLE server from {{ $backup->filename }}? Site files, mail, DNS zones, Apache sites, cron files and the panel database are all overwritten. A copy of the current server state is saved first. You may have to sign in again.');">
                                    @csrf
                                    <button type="submit" class="btn danger small">Restore whole server</button>
                                </form>
                            @endif
                        @endif

                        <form method="POST" action="{{ route($prefix.'.destroy', $backup) }}" class="inline"
                              onsubmit="return confirm('Delete {{ $backup->filename }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="6" class="muted">No backups yet. Set the plan above, or press Create full backup.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>

@if ($adminPanel && isset($tasks))
    @include('partials.task-list', ['tasks' => $tasks, 'heading' => 'Restore tests'])
@endif
