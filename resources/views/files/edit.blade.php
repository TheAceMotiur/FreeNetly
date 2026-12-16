@extends('layouts.app')

@section('title', 'Edit file')

@section('content')
    <div class="panel">
        <div class="fm-head">
            <div>
                <h2 style="margin-bottom:6px">{{ $path }}</h2>
                <p class="muted" style="font-size:13px;margin:0">
                    {{ $website->domain }} · up to 1 MB ·
                    <span id="editorCount">{{ substr_count($content, "\n") + 1 }} lines</span> ·
                    <span id="editorState" class="badge off">All changes are saved</span>
                </p>
            </div>
            <a class="btn ghost small" href="{{ route('files.download', ['website' => $website, 'path' => $path]) }}">Download</a>
        </div>

        <form method="POST" action="{{ route('files.save', $website) }}" id="editorForm">
            @csrf
            <input type="hidden" name="path" value="{{ $path }}">
            <div class="fm-editor">
                <div class="fm-gutter" id="editorGutter" aria-hidden="true">1</div>
                <textarea id="editor" name="content" rows="24" spellcheck="false" wrap="off"
                          aria-label="File content">{{ $content }}</textarea>
            </div>
            <div style="display:flex;gap:8px;margin-top:10px;flex-wrap:wrap;align-items:center">
                <button type="submit" class="btn">Save file</button>
                <a class="btn ghost" href="{{ route('files.browse', ['website' => $website, 'path' => $parent]) }}">Cancel</a>
                <span class="muted" style="font-size:12px">Tab adds 4 spaces. Ctrl+S saves the file.</span>
            </div>
        </form>
    </div>

    <script>
        (function () {
            var textarea = document.getElementById('editor');
            var gutter = document.getElementById('editorGutter');
            var count = document.getElementById('editorCount');
            var state = document.getElementById('editorState');
            var form = document.getElementById('editorForm');

            if (!textarea || !gutter || !form) {
                return;
            }

            var initial = textarea.value;
            var submitting = false;

            function lineCount() {
                return textarea.value.split('\n').length;
            }

            function renderGutter() {
                var total = lineCount();
                var numbers = [];

                for (var i = 1; i <= total; i++) {
                    numbers.push(i);
                }

                gutter.textContent = numbers.join('\n');

                if (count) {
                    count.textContent = total + (total === 1 ? ' line' : ' lines');
                }
            }

            function updateState() {
                var changed = textarea.value !== initial;

                if (state) {
                    state.textContent = changed ? 'Unsaved changes' : 'All changes are saved';
                    state.className = changed ? 'badge warn' : 'badge off';
                }
            }

            function changed() {
                renderGutter();
                updateState();
            }

            textarea.addEventListener('scroll', function () {
                gutter.scrollTop = textarea.scrollTop;
            });

            textarea.addEventListener('input', changed);

            textarea.addEventListener('keydown', function (event) {
                if ((event.ctrlKey || event.metaKey) && (event.key === 's' || event.key === 'S')) {
                    event.preventDefault();
                    if (form.requestSubmit) {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                    return;
                }

                if (event.key === 'Tab') {
                    event.preventDefault();

                    if (event.shiftKey) {
                        var start = textarea.selectionStart;
                        var lineStart = textarea.value.lastIndexOf('\n', start - 1) + 1;
                        var indent = textarea.value.slice(lineStart, lineStart + 4);

                        if (indent === '    ') {
                            textarea.setRangeText('', lineStart, lineStart + 4, 'preserve');
                            changed();
                        } else if (indent.charAt(0) === ' ') {
                            textarea.setRangeText('', lineStart, lineStart + 1, 'preserve');
                            changed();
                        }

                        return;
                    }

                    textarea.setRangeText('    ', textarea.selectionStart, textarea.selectionEnd, 'end');
                    changed();
                }
            });

            form.addEventListener('submit', function () {
                submitting = true;
            });

            window.addEventListener('beforeunload', function (event) {
                if (!submitting && textarea.value !== initial) {
                    event.preventDefault();
                    event.returnValue = '';
                }
            });

            renderGutter();
            updateState();

            var targetLine = {{ (int) $line }};

            if (targetLine > 0) {
                var lines = textarea.value.split('\n');

                if (targetLine <= lines.length) {
                    var offset = 0;

                    for (var n = 0; n < targetLine - 1; n++) {
                        offset += lines[n].length + 1;
                    }

                    textarea.focus();
                    textarea.setSelectionRange(offset, offset + lines[targetLine - 1].length);

                    var lineHeight = parseFloat(window.getComputedStyle(textarea).lineHeight) || 20;
                    textarea.scrollTop = Math.max(0, (targetLine - 5) * lineHeight);
                    gutter.scrollTop = textarea.scrollTop;
                }
            }
        })();
    </script>
@endsection
