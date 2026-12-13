@extends('layouts.app')

@section('title', 'PHP settings')

@section('content')
    <div class="panel">
        <h2>PHP settings for {{ $website->domain }}</h2>
        <p class="muted" style="font-size:14px;margin:0 0 14px">
            These values belong to this site only. They are written to its PHP-FPM pool
            (<code>/etc/php/{{ $website->php_version }}/fpm/pool.d/freenetly-{{ $website->domain }}.conf</code>)
            and stay when you change the PHP version.
        </p>

        <form method="POST" action="{{ route('websites.php-settings.store', $website) }}">
            @csrf
            <div class="field">
                <label>
                    Memory limit (MB)
                    <input type="number" name="php_memory_mb" min="64" max="2048"
                           value="{{ old('php_memory_mb', $website->php_memory_mb) }}" required>
                </label>
                <label>
                    Time limit (seconds)
                    <input type="number" name="php_max_execution" min="30" max="900"
                           value="{{ old('php_max_execution', $website->php_max_execution) }}" required>
                </label>
                <label>
                    Upload limit (MB)
                    <input type="number" name="php_upload_mb" min="1" max="512"
                           value="{{ old('php_upload_mb', $website->php_upload_mb) }}" required>
                </label>
                <label>
                    PHP processes
                    <input type="number" name="php_max_children" min="1" max="32"
                           value="{{ old('php_max_children', $website->php_max_children) }}" required>
                </label>
                <button type="submit" class="btn">Save</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0">
                The upload limit also sets the POST size. A high process count uses more memory.
                The site reloads PHP after a save.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Limits</h2>
        <p class="muted" style="font-size:14px;margin:0">
            Memory: 64 to 2048 MB. Time: 30 to 900 seconds. Upload: 1 to 512 MB.
            Processes: 1 to 32. The server still blocks the functions
            <code>exec</code>, <code>shell_exec</code> and <code>system</code> in this pool.
        </p>
        <p style="margin-top:14px">
            <a class="btn ghost small" href="{{ route('websites.index') }}">Back to websites</a>
        </p>
    </div>
@endsection
