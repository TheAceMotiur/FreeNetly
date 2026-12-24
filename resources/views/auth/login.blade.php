<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Log in · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box">
        <h1>FreeNetly</h1>
        <p>Server control panel. Log in to continue.</p>

        @if (session('status'))
            <div class="flash ok">{{ session('status') }}</div>
        @endif

        @if (session('error'))
            <div class="flash err">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="flash err">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}">
            @csrf
            <label>
                Username or email
                <input type="text" name="email" value="{{ old('email') }}" required autofocus autocomplete="username"
                       autocapitalize="none" autocorrect="off" spellcheck="false"
                       placeholder="{{ config('panel.admin_user') }}">
            </label>
            <label>
                Password
                <input type="password" name="password" required autocomplete="current-password">
            </label>
            <label style="flex-direction:row;align-items:center;gap:8px;font-weight:500">
                <input type="checkbox" name="remember" value="1" style="width:auto"> Remember me
            </label>
            <button type="submit" class="btn">Log in</button>
        </form>

        <p class="muted" style="font-size:13px;margin:14px 0 0">
            Hosting accounts use their username or email and panel password. Server admins use a
            server login (for example {{ config('panel.admin_user') }} or another sudo user) and the
            server password.
        </p>

        @if (config('panel.enforce_ports') && \App\Services\PanelPorts::isAdminPort(request()))
            <p class="muted" style="font-size:13px;margin:10px 0 0">
                This is the admin login. Hosting accounts sign in on the user panel:
                <a href="{{ \App\Services\PanelPorts::userUrl(request(), '/login') }}">{{ \App\Services\PanelPorts::userUrl(request(), '/login') }}</a>
            </p>
        @endif

        <p style="font-size:13px;margin:10px 0 0"><a href="{{ route('password.request') }}">Forgot a hosting account password?</a></p>
    </div>
</div>
</body>
</html>
