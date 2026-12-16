<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Two factor code · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box">
        <h1>Two factor code</h1>
        <p>Open your authenticator app and enter the current 6 digit code. If you cannot open the app, enter one recovery code instead.</p>

        @if ($errors->any())
            <div class="flash err">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.store') }}">
            @csrf
            <label>
                Code
                <input type="text" name="code" inputmode="text" autocomplete="one-time-code" placeholder="123456 or XXXX-XXXX" required autofocus>
            </label>
            <button type="submit" class="btn">Verify</button>
        </form>

        <p style="margin-top:16px"><a href="{{ route('login') }}">Back to login</a></p>
    </div>
</div>
</body>
</html>
