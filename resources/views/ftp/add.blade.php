@extends('layouts.app')

@section('title', 'Add FTP Account')

@section('content')
    <div class="panel">
        <h2>Add an FTP account</h2>

        @if ($websites->isEmpty())
            <p class="muted" style="font-size:13px;margin:0">Create a website first.</p>
        @elseif ($limitReached)
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Your package allows {{ $package->ftp_accounts }} FTP accounts and all slots are in use.
                Delete one on the Manage FTP page first.
            </p>
        @else
            <form method="POST" action="{{ route('ftp.store') }}">
                @csrf
                <div class="field">
                    <label>
                        User name
                        <input type="text" name="username" value="{{ old('username') }}" required maxlength="33"
                               pattern="ftp_[a-z0-9][a-z0-9_]{2,28}" placeholder="ftp_files" autocomplete="off">
                    </label>
                    <label>
                        Password (optional)
                        <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="64"
                               placeholder="Leave empty to make one">
                    </label>
                    <label style="max-width:240px">
                        Website
                        <select name="website_id" required>
                            @foreach ($websites as $site)
                                <option value="{{ $site->id }}" @selected((string) old('website_id') === (string) $site->id)>{{ $site->domain }}</option>
                            @endforeach
                        </select>
                    </label>
                    <button type="submit" class="btn">Add FTP account</button>
                </div>
                <p class="muted" style="font-size:13px;margin:0 0 12px">
                    Pick your own user name and password. The user name starts with ftp_ and uses lower case
                    letters, numbers and _ (3 to 29 letters after ftp_). The login opens in the site folder.
                    Leave the password empty to make a random one. The login and password are shown once on the
                    Manage FTP page. You can change the password later with Set password; the account and its
                    files stay.
                    @if ($package)
                        FTP accounts used: {{ $used }} of {{ $package->ftp_accounts }}.
                    @endif
                </p>
            </form>
        @endif
    </div>

    <p><a class="btn ghost small" href="{{ route('ftp.index') }}">Back to Manage FTP</a></p>
@endsection
