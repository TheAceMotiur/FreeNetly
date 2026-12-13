@extends('layouts.app')

@section('title', 'Search files')

@section('content')
    <div class="panel">
        <h2>Search in {{ $website->domain }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">Results for "{{ $query }}".</p>

        <table>
            <thead>
            <tr>
                <th>Path</th>
                <th>Size</th>
                <th>Changed</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($items as $item)
                <tr>
                    <td>
                        @if ($item['is_dir'])
                            <a href="{{ route('files.browse', ['website' => $website, 'path' => $item['name']]) }}">{{ $item['name'] }}/</a>
                        @else
                            <a href="{{ route('files.edit', ['website' => $website, 'path' => $item['name']]) }}">{{ $item['name'] }}</a>
                        @endif
                    </td>
                    <td class="muted">{{ $item['is_dir'] ? '—' : \App\Services\SystemInfo::formatBytes($item['size']) }}</td>
                    <td class="muted">{{ date('Y-m-d H:i', $item['modified']) }}</td>
                    <td>
                        @unless ($item['is_dir'])
                            <a class="btn ghost small" href="{{ route('files.download', ['website' => $website, 'path' => $item['name']]) }}">Download</a>
                        @endunless
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No file matches "{{ $query }}".</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        <p style="margin:14px 0 0">
            <a class="btn ghost" href="{{ route('files.browse', $website) }}">Back to the file manager</a>
        </p>
    </div>
@endsection
