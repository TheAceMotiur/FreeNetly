@extends('layouts.app')

@section('title', 'Logs · '.$website->domain)

@section('content')
    <div class="panel">
        <h2>Traffic this month</h2>
        <table>
            <tbody>
            <tr>
                <td>Bandwidth</td>
                <td>{{ \App\Services\SystemInfo::formatBytes($traffic) }}</td>
                <td>Disk use</td>
                <td>{{ $disk !== '' ? $disk : 'unknown' }}</td>
            </tr>
            </tbody>
        </table>
        <p class="muted" style="font-size:12px;padding:8px 10px 0">
            The count comes from the access log of this month. A log that turns over
            loses the old counts.
        </p>
    </div>

    <div class="panel">
        <h2>{{ $website->domain }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Document root: <code>{{ $website->document_root }}</code>
            @if ($disk !== '')
                · Disk usage: <strong>{{ $disk }}</strong>
            @endif
            · PHP {{ $website->php_version }}
        </p>

        <div class="tabs">
            <a href="{{ route('websites.logs', ['website' => $website, 'type' => 'access']) }}"
               class="{{ $type === 'access' ? 'active' : '' }}">Access log</a>
            <a href="{{ route('websites.logs', ['website' => $website, 'type' => 'error']) }}"
               class="{{ $type === 'error' ? 'active' : '' }}">Error log</a>
            <a href="{{ route('websites.index') }}">Back to websites</a>
        </div>

        @if ($error)
            <div class="flash err">{{ $error }}</div>
        @endif

        <pre class="logs">{{ $content !== '' ? $content : 'The log is empty.' }}</pre>
        <p class="muted" style="font-size:12px">Last {{ (int) config('panel.log_lines', 200) }} lines.</p>
    </div>
@endsection
