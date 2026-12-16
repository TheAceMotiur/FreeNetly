<div class="panel">
    <h2>Add a cron job</h2>
    <form method="POST" action="{{ route($prefix.'.store') }}">
        @csrf
        <div class="field">
            <label>
                Website (runs as its user)
                <select name="website_id" @required(! auth()->user()->isAdmin())>
                    @if (auth()->user()->isAdmin())
                        <option value="">None (runs as www-data)</option>
                    @else
                        <option value="">Choose a website</option>
                    @endif
                    @foreach ($websites as $website)
                        <option value="{{ $website->id }}" @selected(old('website_id') == $website->id)>
                            {{ $website->domain }} ({{ $website->system_user ?? 'www-data' }})
                        </option>
                    @endforeach
                </select>
            </label>
            <label style="max-width:180px">
                Schedule
                <input type="text" name="schedule" value="{{ old('schedule', '0 3 * * *') }}" placeholder="0 3 * * *" required>
            </label>
            <label>
                Command
                <input type="text" name="command" value="{{ old('command') }}" placeholder="php /var/www/example.com/public_html/artisan schedule:run" required>
            </label>
            <button type="submit" class="btn">Add job</button>
        </div>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Five fields: minute, hour, day, month, weekday. Example: <code>0 3 * * *</code> runs at 03:00 each day.
            The job is written to <code>/etc/cron.d/freenetly-job-&lt;id&gt;</code>.
        </p>
    </form>
</div>

<div class="panel">
    <h2>Cron jobs</h2>
    <table>
        <thead>
        <tr>
            <th>Schedule</th>
            <th>User</th>
            <th>Command</th>
            <th>State</th>
            <th></th>
        </tr>
        </thead>
        <tbody>
        @forelse ($jobs as $job)
            <tr>
                <td><code>{{ $job->schedule }}</code></td>
                <td class="muted">{{ $job->runAs() }}</td>
                <td style="word-break:break-all">
                    {{ $job->command }}
                    @if ($job->last_run_at)
                        <div class="muted" style="font-size:12px;margin-top:4px">
                            Last run {{ $job->last_run_at->format('Y-m-d H:i') }}
                            · exit code {{ $job->last_exit_code ?? '—' }}
                            @if ($job->last_output)
                                <details class="more" style="margin-top:4px">
                                    <summary class="btn ghost small">Last output</summary>
                                    <div class="more-box" style="max-width:520px">
                                        <pre style="white-space:pre-wrap;word-break:break-word;font-size:12px;margin:0">{{ $job->last_output }}</pre>
                                    </div>
                                </details>
                            @endif
                        </div>
                    @endif
                </td>
                <td>
                    @if ($job->enabled)
                        <span class="badge ok">enabled</span>
                    @else
                        <span class="badge off">paused</span>
                    @endif
                </td>
                <td>
                    <div class="row-actions">
                        <details class="more">
                            <summary class="btn ghost small">Edit</summary>
                            <div class="more-box">
                                <form method="POST" action="{{ route($prefix.'.update', $job) }}">
                                    @csrf
                                    <label>
                                        Website (runs as its user)
                                        <select name="website_id" @required(! auth()->user()->isAdmin())>
                                            @if (auth()->user()->isAdmin())
                                                <option value="">None (runs as www-data)</option>
                                            @else
                                                <option value="">Choose a website</option>
                                            @endif
                                            @foreach ($websites as $website)
                                                <option value="{{ $website->id }}" @selected($job->website_id === $website->id)>
                                                    {{ $website->domain }} ({{ $website->system_user ?? 'www-data' }})
                                                </option>
                                            @endforeach
                                        </select>
                                    </label>
                                    <label>
                                        Schedule
                                        <input type="text" name="schedule" value="{{ $job->schedule }}" required maxlength="100">
                                    </label>
                                    <label>
                                        Command
                                        <input type="text" name="command" value="{{ $job->command }}" required maxlength="1000">
                                    </label>
                                    <button type="submit" class="btn small">Save job</button>
                                </form>
                            </div>
                        </details>
                        <form method="POST" action="{{ route($prefix.'.toggle', $job) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn ghost small">{{ $job->enabled ? 'Pause' : 'Resume' }}</button>
                        </form>
                        <form method="POST" action="{{ route($prefix.'.run', $job) }}" class="inline"
                              onsubmit="return confirm('Run this cron job now?');">
                            @csrf
                            <button type="submit" class="btn ghost small">Run now</button>
                        </form>
                        <form method="POST" action="{{ route($prefix.'.destroy', $job) }}" class="inline"
                              onsubmit="return confirm('Delete this cron job?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Delete</button>
                        </form>
                    </div>
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="muted">No cron jobs yet.</td>
            </tr>
        @endforelse
        </tbody>
    </table>
</div>
