@extends('layouts.app')

@section('title', 'Network Tools')

@section('content')
    <div class="panel">
        <h2>Check a domain or an IP address</h2>
        <form method="POST" action="{{ route('network-tools.run') }}">
            @csrf
            <div class="field">
                <label style="max-width:220px">
                    Tool
                    <select name="action">
                        @foreach ($actions as $key => $label)
                            <option value="{{ $key }}" @selected(old('action', $action) === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>
                    Domain or IP address
                    <input type="text" name="host" value="{{ old('host', $host) }}" placeholder="example.com" required maxlength="253">
                </label>
                <button type="submit" class="btn">Run check</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                DNS lookup shows the records that a resolver finds. Ping sends four small packets.
                Traceroute lists the servers on the path to the address.
            </p>
        </form>
    </div>

    @if ($result !== null)
        <div class="panel">
            <h2>{{ $actions[$action] ?? 'Result' }} for {{ $host }}</h2>
            <pre style="white-space:pre-wrap;word-break:break-word;margin:0;font-size:13px">{{ $result !== '' ? $result : 'The command returned no text.' }}</pre>
        </div>
    @endif

    <p><a class="btn ghost small" href="{{ route('domains.index') }}">Back to Manage Domains</a></p>
@endsection
