@php
    $taskItems = $tasks ?? collect();
    $pending = $taskItems->contains(fn ($task) => $task->isPending());
@endphp

@if ($taskItems->isNotEmpty())
    <div class="panel">
        <h2>{{ $heading ?? 'Recent tasks' }}</h2>

        @foreach ($taskItems as $task)
            <div style="padding:10px 0;border-bottom:1px solid #e5e7eb">
                <div style="display:flex;gap:10px;align-items:baseline;flex-wrap:wrap">
                    <strong>
                        @switch($task->status)
                            @case('ok') Done @break
                            @case('failed') Failed @break
                            @case('running') Running @break
                            @default Queued
                        @endswitch
                    </strong>
                    <span class="muted" style="font-size:12px">{{ $task->created_at?->diffForHumans() }}</span>
                </div>

                @if ($task->message)
                    <p style="margin:6px 0 0;font-size:13px">{{ $task->message }}</p>
                @endif

                @if ($task->type === 'wordpress' && $task->status === 'ok' && is_array($task->result))
                    <table style="margin-top:8px">
                        <tbody>
                        <tr><td>Admin page</td><td>{{ $task->result['url'] ?? '' }}</td></tr>
                        <tr><td>User</td><td>{{ $task->result['user'] ?? 'admin' }}</td></tr>
                        <tr><td>Password</td><td><code>{{ $task->result['password'] ?? '' }}</code></td></tr>
                        <tr><td>Database</td><td>{{ $task->result['database'] ?? '' }}</td></tr>
                        </tbody>
                    </table>
                @endif

                @if (in_array($task->type, ['panel-update', 'php-setup'], true) && ! empty($task->result['output']))
                    <pre style="margin-top:8px;max-height:220px;overflow:auto;font-size:12px">{{ $task->result['output'] }}</pre>
                @endif
            </div>
        @endforeach

        @if ($pending)
            <p class="muted" style="font-size:12px;margin:10px 0 0">This page refreshes every 5 seconds.</p>
            <script>setTimeout(function () { location.reload(); }, 5000);</script>
        @endif
    </div>
@endif
