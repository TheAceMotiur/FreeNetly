@extends('layouts.app')

@section('title', 'Edit file')

@section('content')
    <div class="panel">
        <h2>{{ $path }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            {{ $website->domain }} · {{ number_format(strlen($content)) }} characters · up to 1 MB
        </p>

        <form method="POST" action="{{ route('files.save', $website) }}">
            @csrf
            <input type="hidden" name="path" value="{{ $path }}">
            <textarea name="content" rows="24" spellcheck="false"
                      style="width:100%;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;line-height:1.5">{{ $content }}</textarea>
            <div style="display:flex;gap:8px;margin-top:10px">
                <button type="submit" class="btn">Save file</button>
                <a class="btn ghost" href="{{ route('files.browse', ['website' => $website, 'path' => $parent]) }}">Cancel</a>
            </div>
        </form>
    </div>
@endsection
