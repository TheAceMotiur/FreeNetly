@extends('layouts.app')

@section('title', 'File manager')

@section('content')
    @php
        $sortLink = function (string $column) use ($website, $path, $sort, $dir): string {
            $next = $sort === $column && $dir === 'asc' ? 'desc' : 'asc';
            $params = ['website' => $website, 'sort' => $column, 'dir' => $next];

            if ($path !== '') {
                $params['path'] = $path;
            }

            return route('files.browse', $params);
        };
        $sortMark = fn (string $column): string => $sort === $column ? ($dir === 'asc' ? ' ↑' : ' ↓') : '';
    @endphp

    <div class="panel">
        <h2>{{ $website->domain }}</h2>

        @if ($error)
            <div class="flash err" style="margin-bottom:12px">{{ $error }}</div>
        @endif

        <p class="muted" style="font-size:13px;margin:0 0 12px">
            <a href="{{ route('files.browse', $website) }}">site root</a>
            @foreach ($crumbs as $crumb)
                / <a href="{{ route('files.browse', ['website' => $website, 'path' => $crumb['path']]) }}">{{ $crumb['name'] }}</a>
            @endforeach
        </p>

        <form method="GET" action="{{ route('files.search') }}" style="margin-bottom:14px">
            <input type="hidden" name="website" value="{{ $website->id }}">
            <div class="field">
                <label>
                    Find a file
                    <input type="search" name="q" required maxlength="80" placeholder="for example .php or logo">
                </label>
                <button type="submit" class="btn ghost">Search</button>
            </div>
        </form>

        <div style="display:flex;gap:18px;flex-wrap:wrap">
            <form method="POST" action="{{ route('files.upload', $website) }}" enctype="multipart/form-data"
                  style="flex:1;min-width:260px">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="field">
                    <label>
                        Upload files (up to 20 at once)
                        <input type="file" name="files[]" multiple required>
                    </label>
                    <label style="max-width:none;display:flex;align-items:center;gap:6px;font-size:13px">
                        <input type="checkbox" name="overwrite" value="1" style="width:auto;margin:0">
                        Replace existing files
                    </label>
                    <button type="submit" class="btn">Upload</button>
                </div>
            </form>

            <form method="POST" action="{{ route('files.folder', $website) }}" style="flex:1;min-width:220px">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="field">
                    <label>
                        New folder
                        <input type="text" name="name" required maxlength="100">
                    </label>
                    <button type="submit" class="btn ghost">Create folder</button>
                </div>
            </form>

            <form method="POST" action="{{ route('files.new', $website) }}" style="flex:1;min-width:220px">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="field">
                    <label>
                        New file
                        <input type="text" name="name" required maxlength="100" placeholder="for example notes.txt">
                    </label>
                    <button type="submit" class="btn ghost">Create file</button>
                </div>
            </form>
        </div>
    </div>

    <div class="panel">
        <h2>Files in {{ $path === '' ? 'the site root' : $path }}</h2>

        <table>
            <thead>
            <tr>
                <th><a href="{{ $sortLink('name') }}">Name{{ $sortMark('name') }}</a></th>
                <th><a href="{{ $sortLink('size') }}">Size{{ $sortMark('size') }}</a></th>
                <th><a href="{{ $sortLink('modified') }}">Changed{{ $sortMark('modified') }}</a></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @if ($path !== '')
                <tr>
                    <td colspan="4">
                        <a href="{{ route('files.browse', ['website' => $website, 'path' => $parent]) }}">&uarr; Up one folder</a>
                    </td>
                </tr>
            @endif

            @forelse ($items as $item)
                @php($child = $path === '' ? $item['name'] : $path.'/'.$item['name'])
                @php($isImage = ! $item['is_dir'] && in_array(strtolower(pathinfo($item['name'], PATHINFO_EXTENSION)), $imageTypes, true))
                <tr>
                    <td>
                        @if ($item['is_link'])
                            {{ $item['name'] }} <span class="badge off">link</span>
                        @elseif ($item['is_dir'])
                            <a href="{{ route('files.browse', ['website' => $website, 'path' => $child]) }}">{{ $item['name'] }}/</a>
                        @else
                            <a href="{{ route('files.edit', ['website' => $website, 'path' => $child]) }}">{{ $item['name'] }}</a>
                        @endif
                    </td>
                    <td class="muted">
                        {{ $item['is_dir'] ? '—' : \App\Services\SystemInfo::formatBytes($item['size']) }}
                    </td>
                    <td class="muted">{{ date('Y-m-d H:i', $item['modified']) }}</td>
                    <td>
                        <details class="more">
                            <summary class="btn ghost small">Actions</summary>
                            <div class="more-box">
                                @unless ($item['is_dir'])
                                    <a class="btn ghost small" href="{{ route('files.download', ['website' => $website, 'path' => $child]) }}">Download</a>
                                    @if ($isImage)
                                        <a class="btn ghost small" href="{{ route('files.preview', ['website' => $website, 'path' => $child]) }}">Preview</a>
                                    @endif
                                @endunless

                                <form method="POST" action="{{ route('files.archive', $website) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <input type="text" name="name" value="{{ $item['name'] }}.zip" maxlength="76"
                                           aria-label="Archive name for {{ $item['name'] }}">
                                    <button type="submit" class="btn ghost small">Zip</button>
                                </form>

                                @if (! $item['is_dir'] && str_ends_with(strtolower($item['name']), '.zip'))
                                    <form method="POST" action="{{ route('files.extract', $website) }}" class="inline">
                                        @csrf
                                        <input type="hidden" name="path" value="{{ $child }}">
                                        <button type="submit" class="btn ghost small">Unzip</button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('files.copy', $website) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <input type="text" name="folder" placeholder="copy to folder" aria-label="Copy target folder">
                                    <button type="submit" class="btn ghost small">Copy</button>
                                </form>

                                <form method="POST" action="{{ route('files.move', $website) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <input type="text" name="folder" placeholder="move to folder" aria-label="Move target folder">
                                    <button type="submit" class="btn ghost small">Move</button>
                                </form>

                                <form method="POST" action="{{ route('files.chmod', $website) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <select name="mode" aria-label="Permissions for {{ $item['name'] }}">
                                        <option value="644">644</option>
                                        <option value="664">664</option>
                                        <option value="755">755</option>
                                        <option value="775">775</option>
                                        <option value="600">600</option>
                                    </select>
                                    <button type="submit" class="btn ghost small">Permissions</button>
                                </form>

                                <form method="POST" action="{{ route('files.rename', $website) }}" class="inline">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <input type="text" name="name" value="{{ $item['name'] }}"
                                           aria-label="New name for {{ $item['name'] }}">
                                    <button type="submit" class="btn ghost small">Rename</button>
                                </form>

                                <form method="POST" action="{{ route('files.delete', $website) }}" class="inline"
                                      onsubmit="return confirm('Remove {{ $item['name'] }}? This cannot be undone.');">
                                    @csrf
                                    <input type="hidden" name="path" value="{{ $child }}">
                                    <button type="submit" class="btn danger small">Delete</button>
                                </form>
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">This folder is empty.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if (count($items) >= 500)
            <p class="muted" style="font-size:12px;padding:8px 10px 0">
                This folder holds more items than one page shows. Only the first 500 are listed.
                Use the search above to find the other items.
            </p>
        @endif

        <p class="muted" style="font-size:12px;padding:8px 10px 0">
            Text files up to 1 MB open in the editor. You can upload up to 20 files at once, each up to 32 MB.
            Downloads go up to 64 MB. Image previews (JPG, PNG, GIF, WEBP, BMP, ICO) go up to 5 MB.
            Click a column title to sort. Up to 500 items are listed.
        </p>
    </div>
@endsection
