@extends('layouts.app')

@section('title', 'Site tools · '.$website->domain)

@section('content')
    <div class="panel">
        <h2>Rules for {{ $website->domain }}</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The panel writes these rules to one Apache file and reloads Apache.
            If Apache refuses a rule, the old file stays.
        </p>

        <table>
            <thead>
            <tr>
                <th>Type</th>
                <th>From</th>
                <th>To</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rules as $rule)
                <tr>
                    <td>
                        @if ($rule->kind === 'redirect')
                            <span class="badge ok">redirect {{ $rule->code }}</span>
                        @elseif ($rule->kind === 'deny')
                            <span class="badge off">blocked address</span>
                        @else
                            <span class="badge off">error {{ $rule->code }}</span>
                        @endif
                    </td>
                    <td><code>{{ $rule->path }}</code></td>
                    <td class="muted">{{ $rule->target !== '' ? $rule->target : '—' }}</td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('websites.tools.destroy', [$website, $rule->id]) }}" class="inline"
                              onsubmit="return confirm('Remove this rule?');">
                            @csrf
                            <button type="submit" class="btn danger small">Remove</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No rules yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Add a redirect</h2>
        <form method="POST" action="{{ route('websites.tools.store', $website) }}">
            @csrf
            <input type="hidden" name="kind" value="redirect">
            <div class="field">
                <label>
                    From path
                    <input type="text" name="path" value="{{ old('path') }}" placeholder="/old-page" required>
                </label>
                <label>
                    To address
                    <input type="text" name="target" value="{{ old('target') }}" placeholder="https://example.com/new-page" required>
                </label>
                <label style="max-width:150px">
                    Code
                    <select name="code">
                        @foreach ($redirectCodes as $code)
                            <option value="{{ $code }}" @selected(old('code') == $code)>{{ $code }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn">Add redirect</button>
            </div>
        </form>
    </div>

    <div class="panel">
        <h2>Block an address</h2>
        <form method="POST" action="{{ route('websites.tools.store', $website) }}">
            @csrf
            <input type="hidden" name="kind" value="deny">
            <div class="field">
                <label>
                    IPv4 address
                    <input type="text" name="target" value="{{ old('target') }}" placeholder="203.0.113.10" required>
                </label>
                <button type="submit" class="btn danger">Block the address</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0">
                The visitor gets a 403 answer. Do not block your own address.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Own error page</h2>
        <form method="POST" action="{{ route('websites.tools.store', $website) }}">
            @csrf
            <input type="hidden" name="kind" value="error">
            <div class="field">
                <label style="max-width:150px">
                    Error code
                    <select name="code">
                        @foreach ($errorCodes as $code)
                            <option value="{{ $code }}" @selected(old('code') == $code)>{{ $code }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Page in the site
                    <input type="text" name="path" value="{{ old('path') }}" placeholder="/404.html" required>
                </label>
                <button type="submit" class="btn">Use this page</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0">
                Upload the file to the site first. The path starts at the site folder.
            </p>
        </form>
    </div>

    <p><a class="btn ghost small" href="{{ route('websites.index') }}">Back to the websites</a></p>
@endsection
