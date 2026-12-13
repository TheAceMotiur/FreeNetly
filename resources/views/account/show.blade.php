@extends('layouts.app')

@section('title', 'Account')

@section('content')
    <div class="panel">
        <h2>Package</h2>

        @if ($package)
            <table>
                <tbody>
                <tr>
                    <td>Primary domain</td>
                    <td>{{ $user->domain }}</td>
                    <td>Package</td>
                    <td>{{ $package->name }}</td>
                </tr>
                <tr>
                    <td>Login</td>
                    <td>{{ $user->email }}</td>
                    <td>Disk space</td>
                    <td>{{ number_format($package->disk_mb / 1024, 2) }} GB</td>
                </tr>
                </tbody>
            </table>
        @else
            <p class="muted" style="font-size:13px;margin:0">
                No package is assigned to this login. An admin can add one in the admin panel.
            </p>
        @endif
    </div>

    <div class="panel">
        <h2>Password</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            @if ($user->password_changed_at)
                Your password was changed on {{ $user->password_changed_at->format('Y-m-d H:i') }}.
            @else
                Change the password that you received when the account was made.
            @endif
        </p>
        <a class="btn ghost small" href="{{ route('password.change') }}">Change the password</a>
    </div>

    @if ($package)
        <div class="panel">
            <h2>Limits</h2>
            <table>
                <thead>
                <tr>
                    <th>Resource</th>
                    <th>Used</th>
                    <th>Allowed</th>
                    <th style="width:32%">Use</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($usage as $item)
                    <tr>
                        <td>{{ $item['label'] }}</td>
                        <td>{{ $item['used'] }}</td>
                        <td>{{ $item['limit'] }}</td>
                        <td>
                            <div class="bar"><span style="width: {{ $item['percent'] }}%"></span></div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <p class="muted" style="font-size:12px;padding:8px 10px 0">
                The package sets these limits. Disk use and bandwidth come from the
                server. The FTP, database and domain counts are live.
            </p>
        </div>
    @endif
@endsection
