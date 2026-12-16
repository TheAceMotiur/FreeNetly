@extends('layouts.app')

@section('title', 'Search files')

@section('content')
    <div class="panel">
        <h2>Search in {{ $website->domain }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            {{ $mode === 'content' ? 'Files that hold the text' : 'Files with a name that holds' }} "{{ $query }}".
        </p>

        <form method="GET" action="{{ route('files.search') }}" style="margin-bottom:14px">
            <input type="hidden" name="website" value="{{ $website->id }}">
            <div class="field" style="margin-bottom:0">
                <label style="flex:2">
                    Search text
                    <input type="search" name="q" value="{{ $query }}" required maxlength="80">
                </label>
                <label style="flex:0 1 180px;min-width:150px">
                    Look in
                    <select name="mode">
                        <option value="name" @selected($mode === 'name')>File names</option>
                        <option value="content" @selected($mode === 'content')>File text</option>
                    </select>
                </label>
                <button type="submit" class="btn ghost">Search again</button>
            </div>
        </form>

        @if ($mode === 'content')
            <table>
                <thead>
                <tr>
                    <th>File</th>
                    <th>Line</th>
                    <th>Matching text</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @forelse ($items as $item)
                    <tr>
                        <td>
                            <a href="{{ route('files.edit', ['website' => $website, 'path' => $item['path'], 'line' => $item['line']]) }}">{{ $item['path'] }}</a>
                        </td>
                        <td class="muted">{{ $item['line'] }}</td>
                        <td><code style="word-break:break-word">{{ $item['snippet'] }}</code></td>
                        <td>
                            <a class="btn ghost small" href="{{ route('files.download', ['website' => $website, 'path' => $item['path']]) }}">Download</a>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="4" class="muted">No file holds the text "{{ $query }}".</td>
                    </tr>
                @endforelse
                </tbody>
            </table>

            <p class="muted" style="font-size:12px;padding:8px 10px 0">
                Text search looks inside text files of up to 100 matches. It skips binary files and the .git folder.
                Open a match to jump to that line in the editor.
            </p>
        @else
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
        @endif

        <p style="margin:14px 0 0">
            <a class="btn ghost" href="{{ route('files.browse', $website) }}">Back to the file manager</a>
        </p>
    </div>
@endsection
