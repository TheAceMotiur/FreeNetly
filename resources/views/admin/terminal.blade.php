@extends('layouts.whm')

@section('title', 'Terminal')

@section('content')
    @php
        $prompt = 'root@'.$host;
    @endphp

    <style>
        .term{background:#0b1020;border:1px solid #1e2742;border-radius:12px;overflow:hidden;box-shadow:0 12px 30px rgba(11,16,32,.18);font-family:ui-monospace,SFMono-Regular,Menlo,Consolas,'Courier New',monospace}
        .term-bar{display:flex;align-items:center;gap:8px;padding:10px 14px;background:#141b30;border-bottom:1px solid #1e2742;color:#95a1c0;font-size:12px}
        .term-dots{display:flex;gap:6px;margin-right:6px}
        .term-dot{display:inline-block;width:10px;height:10px;border-radius:50%}
        .term-dot.r{background:#ff5f57}.term-dot.y{background:#febc2e}.term-dot.g{background:#28c840}
        .term-title{flex:1;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
        .term-actions{display:flex;gap:6px}
        .term-btn{display:inline-block;background:#1e2742;color:#cbd5f0;border:1px solid #2b365a;border-radius:6px;padding:4px 10px;font-family:inherit;font-size:12px;line-height:1.4;cursor:pointer;text-decoration:none}
        .term-btn:hover{background:#273255;color:#fff}
        .term-btn:focus-visible{outline:2px solid #60a5fa;outline-offset:1px}
        .term-body{height:62vh;min-height:340px;overflow-y:auto;padding:14px 16px 18px;background:#0b1020;color:#d5daea;font-size:13px;line-height:1.55;cursor:text}
        .term-line{margin:0;white-space:pre-wrap;word-break:break-word;font-family:inherit;font-size:inherit}
        .term-entry{margin-bottom:12px}
        .term-out{margin:2px 0 0;color:#c7cee0}
        .term-out.err{color:#fca5a5}
        .term-cmd{color:#e2e8f0}
        .term-user{color:#4ade80;font-weight:600}
        .term-path{color:#60a5fa}
        .term-sign{color:#4ade80}
        .term-note{color:#8491b0}
        .term-matches{margin:0 0 6px;color:#8491b0}
        .term-form{display:flex;align-items:baseline;flex-wrap:wrap;margin:0}
        .term .term-input[type=text]{flex:1;min-width:140px;width:auto;background:transparent;border:0;border-radius:0;box-shadow:none;outline:0;color:#f1f5f9;font-family:inherit;font-size:inherit;line-height:inherit;padding:0 0 0 2px;caret-color:#4ade80}
        .term .term-input[type=text]:focus{outline:0;border:0;box-shadow:none}
        .term-hint{margin:10px 2px 0;font-size:12px;color:#8491b0}
        @media (max-width:640px){.term-title{display:none}.term-bar{justify-content:space-between}}
    </style>

    <div class="term">
        <div class="term-bar">
            <span class="term-dots" aria-hidden="true">
                <span class="term-dot r"></span><span class="term-dot y"></span><span class="term-dot g"></span>
            </span>
            <span class="term-title">{{ $prompt }} — FreeNetly WHM Terminal</span>
            <span class="term-actions">
                <button type="button" class="term-btn" id="termCopy">Copy output</button>
                <a class="term-btn" id="termDownload" href="{{ route('admin.terminal.download', [], false) }}">Download</a>
            </span>
        </div>

        <div class="term-body" id="termBody" tabindex="-1" aria-label="Terminal output">
            @if (count($history) === 0)
                <div class="term-entry">
                    <p class="term-line term-note">FreeNetly WHM terminal. Type a command and press Enter.</p>
                    <p class="term-line term-note">Type clear to empty the screen. Type cd /path to change the folder. Press Tab to complete a folder name.</p>
                </div>
            @endif

            @foreach (array_reverse($history) as $entry)
                <div class="term-entry">
                    <div class="term-line term-cmd"><span class="term-user">{{ $prompt }}</span>:<span class="term-path">{{ $entry['folder'] }}</span><span class="term-sign">#</span> {{ $entry['command'] }}</div>
                    @if (($entry['output'] ?? '') !== '')
                        <pre class="term-line term-out{{ ! empty($entry['error']) ? ' err' : '' }}">{{ $entry['output'] }}</pre>
                    @endif
                </div>
            @endforeach

            <p class="term-line term-matches" id="termMatches" hidden></p>

            <form method="POST" action="{{ route('admin.terminal.run', [], false) }}" class="term-form" id="termForm"
                  data-folder="{{ $folder }}" data-complete="{{ route('admin.terminal.complete', [], false) }}">
                @csrf
                <input type="hidden" name="folder" value="{{ $folder }}">
                <span class="term-user">{{ $prompt }}</span>:<span class="term-path">{{ $folder }}</span><span class="term-sign">#</span>&nbsp;
                <input id="command" name="command" class="term-input" type="text" autocomplete="off" autocorrect="off" autocapitalize="off" spellcheck="false" autofocus aria-label="Command">
            </form>
        </div>
    </div>

    <p class="term-hint">
        Commands run as root on this server and stop after 60 seconds. Only server administrators can use this page.
    </p>

    <script>
        (function () {
            var body = document.getElementById('termBody');
            var input = document.getElementById('command');
            var form = document.getElementById('termForm');
            var suggest = document.getElementById('termMatches');
            var copyBtn = document.getElementById('termCopy');
            var last = @json($history[0]['command'] ?? '');
            var completing = false;

            if (body) {
                body.scrollTop = body.scrollHeight;

                body.addEventListener('click', function (event) {
                    if (!input || event.target.closest('a, button')) {
                        return;
                    }

                    if (!window.getSelection || String(window.getSelection()) === '') {
                        input.focus();
                    }
                });
            }

            function transcript() {
                var lines = [];

                document.querySelectorAll('#termBody .term-entry').forEach(function (entry) {
                    var cmd = entry.querySelector('.term-cmd');
                    var out = entry.querySelector('.term-out');

                    if (cmd) {
                        lines.push(cmd.textContent);
                    }

                    if (out) {
                        lines.push(out.textContent);
                    }
                });

                return lines.length ? lines.join('\n') + '\n' : '';
            }

            if (copyBtn) {
                copyBtn.addEventListener('click', function () {
                    var text = transcript();

                    function done() {
                        copyBtn.textContent = 'Copied';
                        setTimeout(function () { copyBtn.textContent = 'Copy output'; }, 1500);
                    }

                    if (navigator.clipboard && navigator.clipboard.writeText) {
                        navigator.clipboard.writeText(text).then(done, fallback);
                    } else {
                        fallback();
                    }

                    function fallback() {
                        var area = document.createElement('textarea');
                        area.value = text;
                        area.style.position = 'fixed';
                        area.style.opacity = '0';
                        document.body.appendChild(area);
                        area.select();

                        try {
                            document.execCommand('copy');
                            done();
                        } catch (error) {
                            // Nothing to copy, or the browser refused.
                        }

                        area.remove();
                    }
                });
            }

            if (!input) {
                return;
            }

            function showMatches(matches) {
                if (!suggest) {
                    return;
                }

                suggest.textContent = matches.length ? 'Folders: ' + matches.join('  ') : '';
                suggest.hidden = matches.length === 0;
            }

            function completeFolder() {
                var value = input.value;
                var token;

                if (value === 'cd' || value === 'cd ') {
                    token = '';
                } else if (value.indexOf('cd ') === 0) {
                    token = value.slice(3);
                } else {
                    return;
                }

                if (/\s/.test(token) || completing || !form) {
                    return;
                }

                completing = true;

                fetch(form.dataset.complete + '?token=' + encodeURIComponent(token) + '&folder=' + encodeURIComponent(form.dataset.folder), {
                    headers: { 'Accept': 'application/json' },
                    credentials: 'same-origin'
                })
                    .then(function (response) { return response.ok ? response.json() : { matches: [] }; })
                    .then(function (data) {
                        var matches = ((data && data.matches) || []).slice().sort();

                        if (matches.length === 0) {
                            showMatches([]);
                            return;
                        }

                        if (matches.length === 1) {
                            input.value = 'cd ' + matches[0] + '/';
                            showMatches([]);
                            return;
                        }

                        var common = matches.reduce(function (a, b) {
                            var i = 0;
                            while (i < a.length && i < b.length && a[i] === b[i]) {
                                i++;
                            }
                            return a.slice(0, i);
                        });

                        if (common.length > token.length) {
                            input.value = 'cd ' + common;
                        }

                        showMatches(matches.map(function (name) { return name + '/'; }));
                    })
                    .catch(function () { showMatches([]); })
                    .then(function () { completing = false; });
            }

            input.addEventListener('input', function () { showMatches([]); });

            input.addEventListener('keydown', function (event) {
                if (event.key === 'Tab') {
                    event.preventDefault();
                    completeFolder();
                    return;
                }

                if (event.key === 'ArrowUp' && last !== '') {
                    event.preventDefault();
                    input.value = last;
                }

                if (event.key === 'ArrowDown') {
                    event.preventDefault();
                    input.value = '';
                }
            });
        })();
    </script>
@endsection
