@extends('layouts.app')

@section('title', 'File manager')
@section('content-class', 'content-fm')

@section('content')
@php
    $iconFor = function (string $name, bool $isDir): array {
        if ($isDir) {
            return ['folder', ''];
        }

        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));

        return match ($extension) {
            'php', 'phtml', 'php5', 'php7', 'php8', 'blade' => ['php', 'PHP'],
            'js', 'mjs', 'cjs', 'jsx' => ['js', 'JS'],
            'ts', 'tsx' => ['ts', 'TS'],
            'css' => ['css', 'CSS'],
            'scss', 'sass', 'less' => ['scss', 'SCSS'],
            'html', 'htm', 'xhtml' => ['html', 'HTML'],
            'json', 'map' => ['json', '{}'],
            'md', 'markdown' => ['md', 'MD'],
            'xml', 'svg' => ['xml', 'XML'],
            'sql' => ['sql', 'SQL'],
            'py' => ['py', 'PY'],
            'sh', 'bash', 'zsh' => ['sh', 'SH'],
            'zip', 'tar', 'gz', 'tgz', 'rar', '7z', 'bz2', 'xz' => ['zip', 'ZIP'],
            'jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'ico', 'avif' => ['img', 'IMG'],
            'txt', 'log', 'ini', 'conf', 'env', 'yml', 'yaml', 'toml', 'htaccess' => ['txt', 'TXT'],
            default => ['other', $extension === '' ? '?' : strtoupper(substr($extension, 0, 3))],
        };
    };

    $folderLabel = $path === '' ? $website->domain : $path;
    $openName = $openPath ? basename($openPath) : '';
    [$openIconClass, $openIconLabel] = $openPath ? $iconFor($openName, false) : ['other', ''];
@endphp

<section class="fm-workspace" id="fmWorkspace"
    data-tree-url="{{ route('files.tree', $website) }}"
    data-open-url="{{ route('files.open', $website) }}"
    data-save-url="{{ route('files.save', $website) }}"
    data-upload-url="{{ route('files.upload', $website) }}"
    data-folder-url="{{ route('files.folder', $website) }}"
    data-new-url="{{ route('files.new', $website) }}"
    data-delete-url="{{ route('files.delete', $website) }}"
    data-rename-url="{{ route('files.rename', $website) }}"
    data-archive-url="{{ route('files.archive', $website) }}"
    data-extract-url="{{ route('files.extract', $website) }}"
    data-chmod-url="{{ route('files.chmod', $website) }}"
    data-copy-url="{{ route('files.copy', $website) }}"
    data-move-url="{{ route('files.move', $website) }}"
    data-bulk-url="{{ route('files.bulk', $website) }}"
    data-download-url="{{ route('files.download', $website) }}"
    data-preview-url="{{ route('files.preview', $website) }}"
    data-edit-url="{{ route('files.edit', $website) }}"
    data-browse-url="{{ route('files.browse', $website) }}"
    data-website="{{ $website->domain }}"
    data-website-id="{{ $website->id }}"
    data-root-path="{{ $path }}"
    data-open-path="{{ $openPath }}"
    data-line="{{ $line }}"
    data-show-hidden="{{ $showHidden ? '1' : '0' }}"
    data-image-types="{{ implode(',', $imageTypes) }}"
    data-csrf="{{ csrf_token() }}">

    <div class="fm-activity" aria-label="File manager tools">
        <button type="button" class="fm-act-btn active" data-fm-panel="explorer" title="Explorer" aria-label="Explorer">
            <x-icon name="file" />
        </button>
        <button type="button" class="fm-act-btn" data-fm-panel="search" title="Search files" aria-label="Search files">
            <x-icon name="search" />
        </button>
        <button type="button" class="fm-act-btn" id="fmActUpload" title="Upload files" aria-label="Upload files">
            <x-icon name="upload" />
        </button>
        <button type="button" class="fm-act-btn" id="fmActNewFile" title="New file" aria-label="New file">
            <x-icon name="file-plus" />
        </button>
        <button type="button" class="fm-act-btn" id="fmActNewFolder" title="New folder" aria-label="New folder">
            <x-icon name="folder-plus" />
        </button>
        <div class="fm-act-bottom">
            <a class="fm-act-btn" href="{{ route('files.index') }}" title="Switch website" aria-label="Switch website">
                <x-icon name="globe" />
            </a>
        </div>
    </div>

    <aside class="fm-side" id="fmSide" aria-label="File explorer">
        <div class="fm-panel" id="fmExplorerPanel">
            <div class="fm-side-title">
                <span title="{{ $website->domain }}{{ $path !== '' ? ' / '.$path : '' }}">Explorer · {{ $website->domain }}</span>
                <div class="fm-side-actions">
                    <button type="button" class="fm-icon-btn" id="fmSideNewFile" title="New file" aria-label="New file">
                        <x-icon name="file-plus" />
                    </button>
                    <button type="button" class="fm-icon-btn" id="fmSideNewFolder" title="New folder" aria-label="New folder">
                        <x-icon name="folder-plus" />
                    </button>
                    <button type="button" class="fm-icon-btn" id="fmSideRefresh" title="Refresh files" aria-label="Refresh files">
                        <x-icon name="refresh" />
                    </button>
                </div>
            </div>
            <div class="fm-tree-wrap" id="fmTreeWrap">
                <div class="fm-tree" id="fmTree" role="tree" aria-label="Files">
                    @forelse ($items as $item)
                        @php
                            $extension = strtolower(pathinfo((string) $item['name'], PATHINFO_EXTENSION));
                            $isImage = ! $item['is_dir'] && in_array($extension, $imageTypes, true);
                            [$iconClass, $iconLabel] = $iconFor((string) $item['name'], (bool) $item['is_dir']);
                            $child = $path === '' ? $item['name'] : $path.'/'.$item['name'];
                            $href = $item['is_dir']
                                ? route('files.browse', ['website' => $website, 'path' => $child])
                                : ($isImage
                                    ? route('files.preview', ['website' => $website, 'path' => $child])
                                    : route('files.edit', ['website' => $website, 'path' => $child]));
                        @endphp
                        <div class="fm-row {{ $item['is_dir'] ? 'fm-folder' : 'fm-file' }}{{ $item['is_link'] ? ' dim' : '' }}"
                             data-path="{{ $child }}"
                             data-name="{{ $item['name'] }}"
                             data-dir="{{ $item['is_dir'] ? '1' : '0' }}"
                             data-image="{{ $isImage ? '1' : '0' }}"
                             data-zip-name="{{ $item['name'] }}.zip"
                             role="treeitem"
                             tabindex="0"
                             style="padding-left:6px">
                            <input type="checkbox" class="fm-row-check" tabindex="-1" aria-label="Select {{ $item['name'] }}">
                            <button type="button" class="fm-row-toggle{{ $item['is_dir'] ? '' : ' blank' }}" aria-label="{{ $item['is_dir'] ? 'Open folder ' : 'Open file ' }}{{ $item['name'] }}">
                                @if ($item['is_dir'])
                                    <x-icon name="chevron" />
                                @endif
                            </button>
                            @if ($item['is_dir'])
                                <span class="fm-fi fm-fi-folder"><x-icon name="folder" /></span>
                            @else
                                <span class="fm-fi fm-fi-{{ $iconClass }}">{{ $iconLabel }}</span>
                            @endif
                            <a class="fm-row-name" href="{{ $href }}" title="{{ $item['name'] }}">{{ $item['name'] }}</a>
                            @if ($isImage)
                                <a class="fm-row-quick" href="{{ route('files.preview', ['website' => $website, 'path' => $child]) }}" title="Preview" aria-label="Preview {{ $item['name'] }}">
                                    <x-icon name="eye" />
                                </a>
                            @endif
                            <button type="button" class="fm-row-more" title="Actions" aria-label="Actions for {{ $item['name'] }}">
                                <x-icon name="more" stroke-width="2.6" />
                            </button>
                        </div>
                    @empty
                        <div class="fm-tree-empty">This folder is empty.</div>
                    @endforelse
                </div>
            </div>
            <div class="fm-side-foot">
                <button type="button" class="fm-hidden-btn" id="fmHiddenBtn">{{ $showHidden ? 'Hide hidden files' : 'Show hidden files' }}</button>
                <span class="fm-side-path" id="fmSidePath" title="{{ $folderLabel }}">{{ $folderLabel }}</span>
            </div>
        </div>

        <div class="fm-panel fm-search-panel" id="fmSearchPanel" hidden>
            <div class="fm-side-title">
                <span>Search</span>
                <div class="fm-side-actions">
                    <button type="button" class="fm-icon-btn" id="fmSearchClose" title="Back to explorer" aria-label="Back to explorer">
                        <x-icon name="close" />
                    </button>
                </div>
            </div>
            <form method="GET" action="{{ route('files.search') }}" style="display:flex;flex-direction:column;gap:10px">
                <input type="hidden" name="website" value="{{ $website->id }}">
                <label>Search text
                    <input type="search" name="q" id="fmSearchInput" maxlength="80" placeholder="For example functions.php" required>
                </label>
                <label>Where
                    <select name="mode" id="fmSearchMode">
                        <option value="name">File and folder names</option>
                        <option value="content">Text inside files</option>
                    </select>
                </label>
                <button type="submit" class="fm-btn primary"><x-icon name="search" /> Search</button>
                <p class="fm-search-hint">Names: part of a file or folder name. Text: a word or phrase inside files. The results open in the search page.</p>
                <button type="button" class="fm-btn" id="fmSearchBack">Back to explorer</button>
            </form>
        </div>
    </aside>

    <div class="fm-main" id="fmMain">
        <div class="fm-tabs" id="fmTabs" role="tablist" aria-label="Open files">
            @if ($openPath)
                <div class="fm-tab active" data-path="{{ $openPath }}" role="tab" aria-selected="true" title="{{ $openPath }}">
                    <span class="fm-fi fm-fi-{{ $openIconClass }}">{{ $openIconLabel }}</span>
                    <span class="fm-tab-name">{{ $openName }}</span>
                    <span class="fm-tab-dirty" title="Unsaved changes"></span>
                    <button type="button" class="fm-tab-close" aria-label="Close {{ $openName }}" title="Close">
                        <x-icon name="close" />
                    </button>
                </div>
            @endif
        </div>

        <div class="fm-toolbar">
            <button type="button" class="fm-mini-btn fm-toggle-side" id="fmToggleSide" title="Show or hide the file tree" aria-label="Show or hide the file tree">
                <x-icon name="list" /><span class="fm-tool-label">Files</span>
            </button>
            <div class="fm-crumbs" id="fmCrumbs" aria-label="Current folder">
                <button type="button" class="fm-crumb" data-path="">{{ $website->domain }}</button>
                @foreach ($crumbs as $crumb)
                    <span class="fm-crumb-sep">/</span>
                    <button type="button" class="fm-crumb" data-path="{{ $crumb['path'] }}">{{ $crumb['name'] }}</button>
                @endforeach
            </div>
            <div class="fm-tool-btns">
                <button type="button" class="fm-mini-btn" id="fmNewFileBtn" title="New file">
                    <x-icon name="file-plus" /><span class="fm-tool-label">New file</span>
                </button>
                <button type="button" class="fm-mini-btn" id="fmNewFolderBtn" title="New folder">
                    <x-icon name="folder-plus" /><span class="fm-tool-label">New folder</span>
                </button>
                <button type="button" class="fm-mini-btn" id="fmUploadBtn" title="Upload files">
                    <x-icon name="upload" /><span class="fm-tool-label">Upload</span>
                </button>
                <button type="button" class="fm-mini-btn primary" id="fmSaveBtn" title="Save file (Ctrl+S)" disabled>
                    <x-icon name="save" /><span>Save file</span>
                </button>
            </div>
        </div>

        <div class="fm-editor-area" id="fmEditorArea">
            <div class="fm-welcome" id="fmWelcome" @if ($openPath) hidden @endif>
                <div class="fm-welcome-card">
                    <div class="fm-welcome-mark"><x-icon name="folder" /></div>
                    <h2>File manager</h2>
                    <p>Choose a file in the explorer to open it here. Write code, upload files, move folders and make archives without leaving this page.</p>
                    <div class="fm-welcome-actions">
                        <button type="button" class="fm-btn primary" id="fmWelcomeNew"><x-icon name="file-plus" /> New file</button>
                        <button type="button" class="fm-btn" id="fmWelcomeUpload"><x-icon name="upload" /> Upload files</button>
                        <a class="fm-btn" href="{{ route('files.search', ['website' => $website->id]) }}"><x-icon name="search" /> Search files</a>
                        <a class="fm-btn" href="{{ route('files.index') }}"><x-icon name="globe" /> Switch website</a>
                    </div>
                    <div class="fm-welcome-keys">
                        <kbd>Ctrl + S</kbd><span>Save the open file</span>
                        <kbd>Tab</kbd><span>Add spaces (Shift + Tab removes them)</span>
                        <kbd>Right click</kbd><span>Rename, copy, move, zip, permissions or delete</span>
                        <kbd>Tick files</kbd><span>Select files for bulk actions</span>
                    </div>
                </div>
            </div>

            <div class="fm-pane" id="fmTextPane" @if (! $openPath) hidden @endif>
                <div class="fm-editor-grid">
                    <div class="fm-gutter" id="fmGutter" aria-hidden="true">1</div>
                    <div class="fm-code">
                        <pre class="fm-highlight" id="fmHighlight" aria-hidden="true"><code id="fmHighlightCode"></code></pre>
                        @if ($openPath)
                            <textarea id="fmTextarea" spellcheck="false" wrap="off" autocomplete="off" autocorrect="off" autocapitalize="off" aria-label="File content">{{ $content }}</textarea>
                        @else
                            <textarea id="fmTextarea" spellcheck="false" wrap="off" autocomplete="off" autocorrect="off" autocapitalize="off" aria-label="File content"></textarea>
                        @endif
                    </div>
                </div>
            </div>

            <div class="fm-pane fm-image-pane" id="fmImagePane" hidden>
                <div class="fm-image-wrap"><img id="fmImage" alt=""></div>
                <div class="fm-image-info">
                    <strong id="fmImageName"></strong>
                    <span id="fmImageSize"></span>
                    <a class="fm-btn" id="fmImageDownload" href="#"><x-icon name="download" /> Download</a>
                </div>
            </div>
        </div>

        <div class="fm-bulkbar" id="fmBulkBar" hidden>
            <span class="fm-bulk-count" id="fmBulkCount">0 selected</span>
            <button type="button" class="fm-mini-btn" data-bulk="zip"><x-icon name="archive" /> Zip</button>
            <button type="button" class="fm-mini-btn" data-bulk="copy"><x-icon name="copy" /> Copy to…</button>
            <button type="button" class="fm-mini-btn" data-bulk="move"><x-icon name="arrow-right" /> Move to…</button>
            <button type="button" class="fm-mini-btn" data-bulk="chmod"><x-icon name="lock" /> Permissions</button>
            <button type="button" class="fm-mini-btn danger" data-bulk="delete"><x-icon name="trash" /> Delete</button>
            <button type="button" class="fm-mini-btn" id="fmBulkClear">Clear</button>
        </div>

        <div class="fm-status" id="fmStatusBar">
            <div class="fm-status-left">
                <span class="fm-status-item" id="fmStatusMessage" title="Status">Ready</span>
            </div>
            <div class="fm-status-right">
                <span class="fm-status-item" id="fmStatusCursor" title="Line and column">Ln 1, Col 1</span>
                <span class="fm-status-item fm-hide-mobile" id="fmStatusLang">Text</span>
                <span class="fm-status-item" id="fmStatusDirty" hidden>● Unsaved</span>
                <span class="fm-status-item fm-hide-mobile">UTF-8</span>
                <span class="fm-status-item fm-hide-mobile">Spaces: 4</span>
                <span class="fm-status-item fm-hide-mobile" id="fmStatusFolder" title="Current folder">{{ $folderLabel }}</span>
            </div>
        </div>
    </div>

    <div class="fm-modal-backdrop" id="fmModal" hidden>
        <div class="fm-modal" role="dialog" aria-modal="true" aria-labelledby="fmModalTitle">
            <div class="fm-modal-head">
                <h2 id="fmModalTitle"></h2>
                <button type="button" class="fm-modal-x" data-fm-close title="Close" aria-label="Close">
                    <x-icon name="close" />
                </button>
            </div>
            <form id="fmModalForm" autocomplete="off">
                <div class="fm-modal-body">
                    <div class="fm-modal-error" id="fmModalError" role="alert"></div>
                    <div id="fmModalFields" style="display:flex;flex-direction:column;gap:10px"></div>
                </div>
                <div class="fm-modal-foot">
                    <button type="button" class="fm-btn" data-fm-close>Cancel</button>
                    <button type="submit" class="fm-btn primary" id="fmModalSubmit">OK</button>
                </div>
            </form>
        </div>
    </div>

    <div class="fm-menu" id="fmMenu" hidden role="menu"></div>
    <div class="fm-toasts" id="fmToasts" aria-live="polite"></div>
    <div class="fm-drop-veil" id="fmDropVeil" hidden>Drop files to upload to <span id="fmDropFolder"></span></div>
</section>

<script src="{{ url('js/file-manager.js') }}?v={{ config('panel.version') }}"></script>
@endsection
