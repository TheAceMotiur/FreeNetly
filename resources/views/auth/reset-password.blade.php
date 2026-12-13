<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Set a new password · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box">
        <h1>Set a new password</h1>

        @if ($errors->any())
            <div class="flash err">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <label>
                Email
                <input type="email" name="email" value="{{ old('email', $email) }}" required autocomplete="username">
            </label>
            <label>
                New password
                <input type="password" name="password" required autocomplete="new-password">
            </label>
            <label>
                Repeat the new password
                <input type="password" name="password_confirmation" required autocomplete="new-password">
            </label>
            <p class="muted" style="font-size:12px;margin:0 0 10px">Use 12 characters or more, with letters and numbers.</p>
            <button type="submit" class="btn">Save the password</button>
        </form>
    </div>
</div>
</body>
</html>
