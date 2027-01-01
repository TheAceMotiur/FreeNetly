@extends('layouts.app')

@section('title', $method === 'totp' ? 'Two-step login' : 'Login code')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> FreeNetly</a>
        <h1>{{ $method === 'totp' ? 'Enter your app code.' : 'Enter your login code.' }}</h1>
        @if ($method === 'totp')
            <p class="sub">Open your authenticator app and enter the 6-digit code. You can also enter one of your backup codes.</p>
        @else
            <p class="sub">We sent a 6-digit code to your email. It works for 10 minutes.</p>
        @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login.code.verify') }}">
            @csrf

            <div class="field">
                <label for="code">{{ $method === 'totp' ? 'Authenticator code or backup code' : 'Login code' }}</label>
                @if ($method === 'totp')
                    <input id="code" type="text" name="code" value="" class="input" placeholder="123456" required autofocus autocomplete="one-time-code" maxlength="32" style="letter-spacing: 2px;">
                @else
                    <input id="code" type="text" name="code" value="" class="input" placeholder="123456" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="6" style="letter-spacing: 4px;">
                @endif
            </div>

            <button type="submit" class="btn btn-light btn-block">Log in</button>
        </form>

        @if ($method === 'totp')
            <p class="auth-foot">Lost your phone? Use a backup code. No backup code left? Open a support ticket and we check your identity.</p>
        @else
            <p class="auth-foot">Did not get the code? <a href="{{ route('login') }}">Log in again</a> to get a new one.</p>
        @endif
    </div>
</div>
@endsection
