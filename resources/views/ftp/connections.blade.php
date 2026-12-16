@extends('layouts.app')

@section('title', 'FTP Connections')

@section('content')
    @if ($error)
        <div class="flash err">{{ $error }}</div>
    @endif

    <div class="panel">
        <h2>FTP connections ({{ count($connections) }})</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            These FTP logins are open on the server now. Close a connection to sign that person out.
            The account and its files stay.
        </p>
        <table>
            <thead>
            <tr>
                <th>Login</th>
                <th>Website</th>
                <th>IP address</th>
                <th>Online for</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($connections as $connection)
                @php($seconds = (int) $connection['seconds'])
                <tr>
                    <td data-label="Login"><strong>{{ $connection['username'] }}</strong></td>
                    <td class="muted" data-label="Website">{{ $connection['website'] ?? '—' }}</td>
                    <td class="muted" data-label="IP address"><code>{{ $connection['ip'] }}</code></td>
                    <td class="muted" data-label="Online for">
                        @if ($seconds >= 3600)
                            {{ intdiv($seconds, 3600) }} h {{ intdiv($seconds % 3600, 60) }} min
                        @elseif ($seconds >= 60)
                            {{ intdiv($seconds, 60) }} min
                        @else
                            {{ $seconds }} s
                        @endif
                    </td>
                    <td style="text-align:right">
                        <form method="POST" action="{{ route('ftp.disconnect', ['pid' => $connection['pid']]) }}" class="inline"
                              onsubmit="return confirm('Close the FTP connection of {{ $connection['username'] }}?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn danger small">Disconnect</button>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No FTP connection is open now.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <p>
        <a class="btn ghost small" href="{{ route('ftp.connections') }}">Refresh</a>
        <a class="btn ghost small" href="{{ route('ftp.index') }}">Back to Manage FTP</a>
    </p>
@endsection
