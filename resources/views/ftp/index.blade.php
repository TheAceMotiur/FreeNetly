@extends('layouts.app')

@section('title', 'FTP accounts')

@section('content')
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
        <h2>Add an FTP account</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @else
            <form method="POST" action="{{ route('ftp.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Name
                        <input type="text" name="name" value="{{ old('name') }}" required maxlength="30" placeholder="files">
                    </label>
                    <label style="max-width:240px">
                        Website
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}">{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add FTP account</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    The login starts with ftp_ and opens in the site folder. A forgotten password
                    can be replaced with "New password"; the account and its files stay.
                    @if ($package)
                        Your package allows {{ $package->ftp_accounts }} FTP accounts.
                    @endif
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>FTP accounts</h2>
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
                    <td>{{ $account->username }}</td>
                    <td class="muted">{{ $account->website?->domain }}</td>
                    <td class="muted">{{ $account->home }}</td>
                    <td>
                        <div class="row-actions">
                            <form method="POST" action="{{ route('ftp.password', $account) }}" class="inline"
                                  onsubmit="return confirm('Set a new password for {{ $account->username }}? The files stay.');">
                                @csrf
                                <button type="submit" class="btn ghost small">New password</button>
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
                    <td colspan="4" class="muted">No FTP account yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
