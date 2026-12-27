@extends('layouts.app')

@section('title', 'Login code')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> OneNetly</a>
        <h1>Enter your login code.</h1>
        <p class="sub">We sent a 6-digit code to your email. It works for 10 minutes.</p>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login.code.verify') }}">
            @csrf

            <div class="field">
                <label for="code">Login code</label>
                <input id="code" type="text" name="code" value="" class="input" placeholder="123456" required autofocus autocomplete="one-time-code" inputmode="numeric" maxlength="6" style="letter-spacing: 4px;">
            </div>

            <button type="submit" class="btn btn-light btn-block">Log in</button>
        </form>

        <p class="auth-foot">Did not get the code? <a href="{{ route('login') }}">Log in again</a> to get a new one.</p>
    </div>
</div>
@endsection
