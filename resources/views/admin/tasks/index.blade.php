@extends('layouts.whm')

@section('title', 'Slow tasks')

@section('content')
    <div class="panel">
        <h2>Panel tasks</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            A slow task runs in the background: a WordPress install, a panel update,
            a rollback or a restore test. A failed task can run again here.
        </p>

        @if ($tasks->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">No task has run yet.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Task</th>
                    <th>State</th>
                    <th>Time</th>
                    <th>Message</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($tasks as $task)
                    <tr>
                        <td>{{ $task->type }}</td>
                        <td>
                            @switch($task->status)
                                @case('ok') <span class="badge ok">done</span> @break
                                @case('failed') <span class="badge off">failed</span> @break
                                @case('running') <span class="badge warn">running</span> @break
                                @default <span class="badge warn">queued</span>
                            @endswitch
                        </td>
                        <td class="muted">{{ $task->created_at?->format('Y-m-d H:i') }}</td>
                        <td class="muted" style="font-size:12px;max-width:420px;word-break:break-word">
                            {{ \Illuminate\Support\Str::limit((string) $task->message, 200) }}
                        </td>
                        <td>
                            @if ($task->status === 'failed')
                                <form method="POST" action="{{ route('admin.tasks.retry', $task) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Run again</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="panel">
        <h2>Failed jobs</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The queue tried these jobs and stopped. A retry puts the job back in the
            queue. A job that fails again is a bug; read the message first.
        </p>

        @if ($jobs->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">No failed job.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Job</th>
                    <th>Queue</th>
                    <th>Failed</th>
                    <th>Reason</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($jobs as $job)
                    @php($payload = json_decode((string) $job->payload, true) ?: [])
                    <tr>
                        <td>{{ $payload['displayName'] ?? $job->uuid }}</td>
                        <td class="muted">{{ $job->queue }}</td>
                        <td class="muted">{{ $job->failed_at }}</td>
                        <td class="muted" style="font-size:12px;max-width:420px;word-break:break-word">
                            {{ \Illuminate\Support\Str::limit(trim(explode("\n", (string) $job->exception)[0]), 200) }}
                        </td>
                        <td>
                            <div class="row-actions">
                                <form method="POST" action="{{ route('admin.tasks.retry-job', $job->id) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Retry</button>
                                </form>
                                <form method="POST" action="{{ route('admin.tasks.forget-job', $job->id) }}" class="inline"
                                      onsubmit="return confirm('Remove this failed job?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn danger small">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>

            <form method="POST" action="{{ route('admin.tasks.clear-jobs') }}" style="margin-top:12px"
                  onsubmit="return confirm('Remove every failed job?');">
                @csrf
                <button type="submit" class="btn danger">Remove every failed job</button>
            </form>
        @endif
    </div>
@endsection
