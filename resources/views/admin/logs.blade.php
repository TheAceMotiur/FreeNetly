@extends('layouts.whm')

@section('title', 'Panel log')

@section('content')
    <div class="panel">
        <h2>Panel log</h2>
        <p class="muted" style="font-size:13px;margin:0 0 10px">
            The end of <code>{{ $path }}</code>. Older lines rotate each day.
        </p>

        @if (! $exists)
            <p class="muted" style="font-size:13px">The log file does not exist yet.</p>
        @else
            <pre style="max-height:60vh;overflow:auto;font-size:12px;line-height:1.5;white-space:pre-wrap">{{ implode("\n", $lines) }}</pre>
        @endif
    </div>
@endsection
