@extends('layouts.app')

@section('title', 'Manage FTP')

@section('content')
    <div class="panel">
        <h2>FTP tools</h2>
        <div class="row-actions" style="justify-content:flex-start">
            <a class="btn small" href="{{ route('ftp.add') }}">Add FTP Account</a>
            <a class="btn ghost small" href="{{ route('ftp.connections') }}">FTP Connections</a>
        </div>
    </div>

    @if (session('ftp_login'))
        @php($login = session('ftp_login'))
        <div class="panel">
            <h2>FTP login</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">Copy the password now. It is shown only once.</p>
            <table>
                <tbody>
                <tr><td>Host</td><td>{{ $login['host'] }}</td><td>Port</td><td>21</td></tr>
                <tr><td>User</td><td>{{ $login['username'] }}</td><td>Password</td><td><code>{{ $login['password'] }}</code></td></tr>
                </tbody>
            </table>
        </div>
    @endif

    <div class="panel">
        <h2>FTP accounts ({{ $accounts->count() }})</h2>
        <table>
            <thead>
            <tr>
                <th>Login</th>
                <th>Website</th>
                <th>Folder</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($accounts as $account)
                <tr>
                    <td data-label="Login">{{ $account->username }}</td>
                    <td class="muted" data-label="Website">{{ $account->website?->domain }}</td>
                    <td class="muted" data-label="Folder">{{ $account->home }}</td>
                    <td style="text-align:right">
                        <div class="row-actions">
                            <form method="POST" action="{{ route('ftp.password', $account) }}" class="inline">
                                @csrf
                                <input type="password" name="password" minlength="8" maxlength="64" autocomplete="new-password"
                                       placeholder="new password (empty = random)" aria-label="New password for {{ $account->username }}">
                                <button type="submit" class="btn ghost small">Set password</button>
                            </form>
                            <form method="POST" action="{{ route('ftp.destroy', $account) }}" class="inline"
                                  onsubmit="return confirm('Remove the FTP account {{ $account->username }}?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn danger small">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">No FTP account yet. Use Add FTP Account to make the first login.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
