@extends('layouts.app')

@section('title', 'Log in')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> OneNetly</a>
        <h1>Welcome back.</h1>
        <p class="sub">Log in to manage your hosting, domains and orders.</p>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        <form method="POST" action="{{ route('login') }}">
            @csrf

            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" placeholder="you@example.com" required autofocus autocomplete="username">
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" class="input" placeholder="••••••••" required autocomplete="current-password">
            </div>

            <label class="check">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))> Remember me
            </label>

            <button type="submit" class="btn btn-light btn-block">Log in</button>
        </form>

        <p class="auth-foot">New to OneNetly? <a href="{{ route('register') }}">Create an account</a></p>
    </div>
</div>
@endsection
