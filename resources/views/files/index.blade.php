@extends('layouts.app')

@section('title', 'File manager')

@section('content')
    @php
        $baseParams = ['website' => $website];

        if ($path !== '') {
            $baseParams['path'] = $path;
        }

        if ($showHidden) {
            $baseParams['hidden'] = 1;
        }

        $sortLink = function (string $column) use ($baseParams, $sort, $dir): string {
            $next = $sort === $column && $dir === 'asc' ? 'desc' : 'asc';

            return route('files.browse', array_merge($baseParams, ['sort' => $column, 'dir' => $next]));
        };
        $sortMark = fn (string $column): string => $sort === $column ? ($dir === 'asc' ? ' ↑' : ' ↓') : '';
        $toggleParams = array_merge($baseParams, ['sort' => $sort, 'dir' => $dir]);

        if ($showHidden) {
            unset($toggleParams['hidden']);
        } else {
            $toggleParams['hidden'] = 1;
        }
        $hiddenToggle = route('files.browse', $toggleParams);
    @endphp

    <div class="panel">
        <div class="fm-head">
            <div>
                <h2 style="margin-bottom:6px">{{ $website->domain }}</h2>
                <p class="muted" style="font-size:13px;margin:0">
                    <a href="{{ route('files.browse', $website) }}">site root</a>
                    @foreach ($crumbs as $crumb)
                        / <a href="{{ route('files.browse', ['website' => $website, 'path' => $crumb['path']]) }}">{{ $crumb['name'] }}</a>
                    @endforeach
                </p>
            </div>
            <a class="btn ghost small" href="{{ $hiddenToggle }}">
                {{ $showHidden ? 'Hide hidden files' : 'Show hidden files' }}
            </a>
        </div>

        @if ($error)
            <div class="flash err" style="margin-bottom:12px">{{ $error }}</div>
        @endif

        <form method="GET" action="{{ route('files.search') }}" style="margin:12px 0 14px">
            <input type="hidden" name="website" value="{{ $website->id }}">
            <div class="field" style="margin-bottom:0">
                <label style="flex:2">
                    Find a file
                    <input type="search" name="q" required maxlength="80" placeholder="for example .php or logo">
                </label>
                <label style="flex:0 1 180px;min-width:150px">
                    Look in
                    <select name="mode">
                        <option value="name">File names</option>
                        <option value="content">File text</option>
                    </select>
                </label>
                <button type="submit" class="btn ghost">Search</button>
            </div>
        </form>

        <div class="fm-tools">
            <form method="POST" action="{{ route('files.upload', $website) }}" enctype="multipart/form-data"
                  class="fm-tool" id="uploadForm">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="fm-drop" id="dropzone">
                    <label class="fm-drop-label">
                        <strong>Upload files</strong>
                        <span class="muted">Drop files here, or click to choose. Up to 20 files, 32 MB each.</span>
                        <input id="fileInput" type="file" name="files[]" multiple required>
                    </label>
                    <div id="fileList" class="fm-file-list muted"></div>
                </div>
                <div class="fm-tool-row">
                    <label class="fm-check">
                        <input type="checkbox" name="overwrite" value="1">
                        Replace existing files
                    </label>
                    <button type="submit" class="btn">Upload</button>
                </div>
            </form>

            <form method="POST" action="{{ route('files.folder', $website) }}" class="fm-tool">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="field" style="margin-bottom:0">
                    <label>
                        New folder
                        <input type="text" name="name" required maxlength="100">
                    </label>
                    <button type="submit" class="btn ghost">Create folder</button>
                </div>
            </form>

            <form method="POST" action="{{ route('files.new', $website) }}" class="fm-tool">
                @csrf
                <input type="hidden" name="path" value="{{ $path }}">
                <div class="field" style="margin-bottom:0">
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

        <form id="bulkForm" method="POST" action="{{ route('files.bulk', $website) }}">
            @csrf
            <input type="hidden" name="path" value="{{ $path }}">
            <div class="fm-bulk">
                <label class="fm-check">
                    <input type="checkbox" id="selectAll">
                    Select all
                </label>
                <span class="muted" id="bulkCount">0 selected</span>
                <label class="fm-bulk-field" data-bulk-field="action">
                    <span class="sr-only">Bulk action</span>
                    <select name="action" id="bulkAction" aria-label="Bulk action">
                        <option value="delete">Delete selected</option>
                        <option value="move">Move to folder</option>
                        <option value="copy">Copy to folder</option>
                        <option value="chmod">Change permissions</option>
                        <option value="zip">Zip selected</option>
                    </select>
                </label>
                <label class="fm-bulk-field" data-bulk-field="folder" hidden>
                    <span class="sr-only">Target folder</span>
                    <input type="text" name="folder" maxlength="1000" placeholder="target folder (empty = site root)" aria-label="Target folder">
                </label>
                <label class="fm-bulk-field" data-bulk-field="mode" hidden>
                    <span class="sr-only">Permissions</span>
                    <select name="mode" aria-label="Permissions for selected items">
                        <option value="644">644</option>
                        <option value="664">664</option>
                        <option value="755">755</option>
                        <option value="775">775</option>
                        <option value="600">600</option>
                    </select>
                </label>
                <label class="fm-bulk-field" data-bulk-field="name" hidden>
                    <span class="sr-only">Zip name</span>
                    <input type="text" name="name" maxlength="76" placeholder="archive.zip" aria-label="Zip name">
                </label>
                <button type="submit" class="btn small" id="bulkApply">Apply</button>
            </div>
        </form>

        <table>
            <thead>
            <tr>
                <th style="width:28px"></th>
                <th><a href="{{ $sortLink('name') }}">Name{{ $sortMark('name') }}</a></th>
                <th><a href="{{ $sortLink('size') }}">Size{{ $sortMark('size') }}</a></th>
                <th><a href="{{ $sortLink('modified') }}">Changed{{ $sortMark('modified') }}</a></th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @if ($path !== '')
                <tr>
                    <td></td>
                    <td colspan="4">
                        <a href="{{ route('files.browse', array_merge(['website' => $website, 'path' => $parent], $showHidden ? ['hidden' => 1] : [])) }}">&uarr; Up one folder</a>
                    </td>
                </tr>
            @endif

            @forelse ($items as $item)
                @php($child = $path === '' ? $item['name'] : $path.'/'.$item['name'])
                @php($isImage = ! $item['is_dir'] && in_array(strtolower(pathinfo($item['name'], PATHINFO_EXTENSION)), $imageTypes, true))
                <tr>
                    <td>
                        <input type="checkbox" form="bulkForm" name="paths[]" value="{{ $child }}"
                               class="fm-select" aria-label="Select {{ $item['name'] }}">
                    </td>
                    <td>
                        @if ($item['is_link'])
                            {{ $item['name'] }} <span class="badge off">link</span>
                        @elseif ($item['is_dir'])
                            <a href="{{ route('files.browse', array_merge(['website' => $website, 'path' => $child], $showHidden ? ['hidden' => 1] : [])) }}">{{ $item['name'] }}/</a>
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
                    <td colspan="5" class="muted">This folder is empty.</td>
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
            Search by name or by text inside files. Tick files to remove, move, copy, change permissions or zip
            them together. Click a column title to sort. Up to 500 items are listed.
        </p>
    </div>

    <script>
        (function () {
            var bulkForm = document.getElementById('bulkForm');
            var selectAll = document.getElementById('selectAll');
            var boxes = Array.prototype.slice.call(document.querySelectorAll('.fm-select'));
            var count = document.getElementById('bulkCount');
            var action = document.getElementById('bulkAction');
            var apply = document.getElementById('bulkApply');
            var fields = Array.prototype.slice.call(document.querySelectorAll('[data-bulk-field]'));

            function syncBulk() {
                if (!bulkForm) {
                    return;
                }

                var selected = boxes.filter(function (box) { return box.checked; }).length;

                if (count) {
                    count.textContent = selected + ' selected';
                }

                if (selectAll) {
                    selectAll.checked = selected > 0 && selected === boxes.length;
                    selectAll.indeterminate = selected > 0 && selected < boxes.length;
                }

                if (apply) {
                    apply.disabled = selected === 0;
                }

                if (action) {
                    var wanted = action.value;

                    fields.forEach(function (field) {
                        var name = field.getAttribute('data-bulk-field');

                        if (name === 'action') {
                            field.hidden = false;
                        } else if (name === 'folder') {
                            field.hidden = !(wanted === 'move' || wanted === 'copy');
                        } else if (name === 'mode') {
                            field.hidden = wanted !== 'chmod';
                        } else if (name === 'name') {
                            field.hidden = wanted !== 'zip';
                        }
                    });
                }
            }

            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    boxes.forEach(function (box) { box.checked = selectAll.checked; });
                    syncBulk();
                });
            }

            boxes.forEach(function (box) {
                box.addEventListener('change', syncBulk);
            });

            if (action) {
                action.addEventListener('change', syncBulk);
            }

            if (bulkForm) {
                bulkForm.addEventListener('submit', function (event) {
                    var selected = boxes.filter(function (box) { return box.checked; }).length;

                    if (selected === 0) {
                        event.preventDefault();
                        return;
                    }

                    if (action && action.value === 'delete') {
                        if (!confirm('Remove ' + selected + ' selected items? This cannot be undone.')) {
                            event.preventDefault();
                        }
                    }
                });
            }

            syncBulk();

            var dropzone = document.getElementById('dropzone');
            var input = document.getElementById('fileInput');
            var fileList = document.getElementById('fileList');

            if (dropzone && input) {
                function showNames() {
                    if (!fileList) {
                        return;
                    }

                    var names = [];

                    for (var i = 0; i < input.files.length; i++) {
                        names.push(input.files[i].name);
                    }

                    fileList.textContent = names.join(', ');
                }

                input.addEventListener('change', showNames);

                ['dragenter', 'dragover'].forEach(function (name) {
                    dropzone.addEventListener(name, function (event) {
                        event.preventDefault();
                        dropzone.classList.add('over');
                    });
                });

                ['dragleave', 'drop'].forEach(function (name) {
                    dropzone.addEventListener(name, function (event) {
                        event.preventDefault();
                        dropzone.classList.remove('over');
                    });
                });

                dropzone.addEventListener('drop', function (event) {
                    if (event.dataTransfer && event.dataTransfer.files && event.dataTransfer.files.length > 0) {
                        input.files = event.dataTransfer.files;
                        showNames();
                    }
                });
            }
        })();
    </script>
@endsection
