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
                        <input type="text" name="username" value="{{ old('username') }}" required maxlength="32"
                               placeholder="yourname" autocomplete="off">
                    </label>
                    <label>
                        Password (optional)
                        <x-password-input placeholder="Leave empty to make one" aria-label="Password" />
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
                    Pick any user name and password. The user name uses letters, numbers, dots, dashes and _
                    (1 to 32 characters). Capitals become lower case. The login opens in the site folder.
                    Type your own password, or press Generate inside the password box. Leave the password empty
                    to make a random one. The panel uses the password that you type. The login and password are
                    shown once on the Manage FTP page. You can change the password later with Set password; the
                    account and its files stay.
                    @if ($package)
                        FTP accounts used: {{ $used }} of {{ $package->ftp_accounts }}.
                    @endif
                </p>
            </form>
        @endif
    </div>

    <p><a class="btn ghost small" href="{{ route('ftp.index') }}">Back to Manage FTP</a></p>
@endsection
