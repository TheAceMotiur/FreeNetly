@extends('layouts.whm')

@section('title', 'Terminal')

@section('content')
    <style>
        .term-head{display:flex;justify-content:space-between;gap:10px;align-items:center;font-size:13px;margin-bottom:8px}
        .term-cmd,.term-out{margin:0 0 10px;padding:10px 12px;border-radius:8px;font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,monospace;font-size:13px;white-space:pre-wrap;word-break:break-word}
        .term-cmd{background:#f4f5fa;color:#1f2430}
        .term-out{background:#111827;color:#e5e7eb;max-height:420px;overflow:auto}
    </style>

    <div class="panel">
        <h2>Run a command</h2>

        <p class="muted" style="font-size:14px;margin:0 0 12px">
            The command runs as root on this server. It stops after 60 seconds.
            Only a server administrator can use this page.
        </p>

        <form method="POST" action="{{ route('admin.terminal.run') }}">
            @csrf

            <div class="field">
                <label for="folder">
                    Folder
                    <input id="folder" name="folder" type="text" value="{{ old('folder', $folder) }}" placeholder="/root" autocomplete="off">
                </label>
            </div>

            <div class="field">
                <label for="command">
                    Command
                    <input id="command" name="command" type="text" value="{{ old('command') }}" placeholder="uptime" autocomplete="off" required autofocus>
                </label>
                <button type="submit" class="btn">Run</button>
            </div>
        </form>
    </div>

    @forelse ($history as $entry)
        <div class="panel">
            <div class="term-head">
                <code>{{ $entry['folder'] }}</code>
                <span class="muted">{{ $entry['time'] }}</span>
            </div>
            <pre class="term-cmd">$ {{ $entry['command'] }}</pre>
            <pre class="term-out">{{ $entry['output'] }}</pre>
        </div>
    @empty
        <div class="panel">
            <p class="muted" style="font-size:14px;margin:0 0 8px">No command has run yet.</p>
        </div>
    @endforelse
@endsection
