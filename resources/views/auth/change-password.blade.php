<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>New password · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box">
        <h1>New password</h1>
        <p>
            @if ($required)
                You logged in with a password that an admin set. Choose your own password now.
            @else
                Choose a new password for {{ auth()->user()->email }}.
            @endif
        </p>

        @if (session('status'))
            <div class="flash ok">{{ session('status') }}</div>
        @endif

        @if ($errors->any())
            <div class="flash err">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.change.store') }}">
            @csrf
            <label>
                Current password
                <input type="password" name="current_password" required autocomplete="current-password" autofocus>
            </label>
            <label>
                New password
                <input type="password" name="password" required autocomplete="new-password" minlength="12">
            </label>
            <label>
                New password again
                <input type="password" name="password_confirmation" required autocomplete="new-password" minlength="12">
            </label>
            <button type="submit" class="btn">Save the new password</button>
        </form>

        <p style="font-size:13px;margin:14px 0 0">
            Use at least 12 characters, with letters and numbers.
        </p>

        <form method="POST" action="{{ route('logout') }}" style="margin-top:10px">
            @csrf
            <button type="submit" class="btn ghost small">Log out</button>
        </form>
    </div>
</div>
</body>
</html>
