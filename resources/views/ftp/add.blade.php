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
                    The login starts with ftp_ and opens in the site folder. The new password is shown once
                    on the Manage FTP page. A forgotten password can be replaced with "New password";
                    the account and its files stay.
                    @if ($package)
                        FTP accounts used: {{ $used }} of {{ $package->ftp_accounts }}.
                    @endif
                </p>
            </form>
        @endif
    </div>

    <p><a class="btn ghost small" href="{{ route('ftp.index') }}">Back to Manage FTP</a></p>
@endsection
