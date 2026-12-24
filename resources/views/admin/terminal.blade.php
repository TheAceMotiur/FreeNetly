@extends('layouts.whm')

@section('title', 'Terminal')

@section('content')
    @php
        $prompt = 'root@'.$host;
    @endphp

    <link rel="stylesheet" href="{{ url('vendor/xterm/xterm.css') }}?v={{ config('panel.version') }}">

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
        .term-stage{height:64vh;min-height:360px;padding:8px 6px 8px 10px;background:#0b1020}
        .term-screen{width:100%;height:100%}
        .term-hint{margin:10px 2px 0;font-size:12px;color:#6b7280}
        @media (max-width:640px){.term-title{display:none}.term-bar{justify-content:space-between}}
    </style>

    <div class="term" id="terminalWorkspace"
         data-start="{{ route('admin.terminal.start', [], false) }}"
         data-output="{{ route('admin.terminal.output', [], false) }}"
         data-input="{{ route('admin.terminal.input', [], false) }}"
         data-resize="{{ route('admin.terminal.resize', [], false) }}"
         data-reset="{{ route('admin.terminal.reset', [], false) }}">
        <div class="term-bar">
            <span class="term-dots" aria-hidden="true">
                <span class="term-dot r"></span><span class="term-dot y"></span><span class="term-dot g"></span>
            </span>
            <span class="term-title">{{ $prompt }} — FreeNetly WHM Terminal</span>
            <span class="term-actions">
                <button type="button" class="term-btn" id="termCopy">Copy selection</button>
                <button type="button" class="term-btn" id="termRestart">Restart shell</button>
            </span>
        </div>

        <div class="term-stage">
            <div class="term-screen" id="terminalScreen" aria-label="Terminal"></div>
        </div>
    </div>

    <p class="term-hint">
        This is a real shell as root on this server. It runs in tmux and stays open when you close this page.
        Paste with Ctrl+Shift+V or right click. Only server administrators can use this page.
    </p>

    <script src="{{ url('vendor/xterm/xterm.js') }}?v={{ config('panel.version') }}"></script>
    <script src="{{ url('vendor/xterm/addon-fit.js') }}?v={{ config('panel.version') }}"></script>
    <script src="{{ url('js/terminal.js') }}?v={{ config('panel.version') }}"></script>
@endsection
