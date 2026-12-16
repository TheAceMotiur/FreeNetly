@extends('layouts.app')

@section('title', 'Preview image')

@section('content')
    <div class="panel">
        <h2>{{ $path }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            {{ $website->domain }} · {{ \App\Services\SystemInfo::formatBytes($size) }}
        </p>

        <div style="background:#f4f5fa;border:1px solid #e5e7eb;border-radius:8px;padding:14px;text-align:center;overflow:auto">
            <img src="data:{{ $mime }};base64,{{ $data }}" alt="{{ basename($path) }}"
                 style="max-width:100%;height:auto;display:inline-block">
        </div>

        <div style="display:flex;gap:8px;margin-top:12px;flex-wrap:wrap">
            <a class="btn" href="{{ route('files.download', ['website' => $website, 'path' => $path]) }}">Download</a>
            <a class="btn ghost" href="{{ route('files.edit', ['website' => $website, 'path' => $path]) }}">Open in editor</a>
            <a class="btn ghost" href="{{ route('files.browse', ['website' => $website, 'path' => $parent]) }}">Back to the folder</a>
        </div>
    </div>
@endsection
