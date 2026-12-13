@extends('layouts.app')

@section('title', 'File manager')

@section('content')
    <div class="panel">
        <h2>Choose a website</h2>

        @forelse ($sites as $site)
            <p style="margin:0 0 8px">
                <a class="btn ghost" href="{{ route('files.browse', $site) }}">{{ $site->domain }}</a>
            </p>
        @empty
            <p class="muted" style="font-size:13px;margin:0">
                No website exists yet. Create one on the <a href="{{ route('websites.index') }}">Websites page</a>.
            </p>
        @endforelse
    </div>
@endsection
