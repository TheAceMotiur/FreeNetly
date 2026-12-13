<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reset the password · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box">
        <h1>Reset the password</h1>
        <p>Enter the email of your account. The panel sends a link to set a new password.</p>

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

        <form method="POST" action="{{ route('password.email') }}">
            @csrf
            <label>
                Email
                <input type="email" name="email" value="{{ old('email') }}" required autofocus autocomplete="username">
            </label>
            <button type="submit" class="btn">Send the link</button>
        </form>

        <p style="font-size:13px;margin:14px 0 0"><a href="{{ route('login') }}">Back to log in</a></p>
    </div>
</div>
</body>
</html>
