@extends('layouts.app')

@section('title', 'Forgot password')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> FreeNetly</a>
        <h1>Forgot your password?</h1>
        <p class="sub">Enter your email and we send you a link to set a new password.</p>

        <form method="POST" action="{{ route('password.email') }}">
            @csrf

            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" placeholder="you@example.com" required autofocus autocomplete="username">
            </div>

            <button type="submit" class="btn btn-light btn-block">Send reset link</button>
        </form>

        <p class="auth-foot">Remembered it? <a href="{{ route('login') }}">Back to log in</a></p>
    </div>
</div>
@endsection
