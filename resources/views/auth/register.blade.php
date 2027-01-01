@extends('layouts.app')

@section('title', 'Create account')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> FreeNetly</a>
        <h1>Create your account.</h1>
        <p class="sub">Order hosting and domains in a few clicks.</p>

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <div>
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        <form method="POST" action="{{ route('register') }}">
            @csrf
            <input type="hidden" name="ref" value="{{ old('ref', $ref ?? '') }}">

            @if (! empty($ref))
                <p class="hint" style="margin-bottom: 12px;">You were invited with code <b>{{ $ref }}</b>.</p>
            @endif

            <div class="field">
                <label for="name">Name</label>
                <input id="name" type="text" name="name" value="{{ old('name') }}" class="input" placeholder="Your name" required autofocus autocomplete="name">
            </div>

            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" placeholder="you@example.com" required autocomplete="username">
            </div>

            <div class="field">
                <label for="password">Password</label>
                <input id="password" type="password" name="password" class="input" placeholder="At least 8 characters" required autocomplete="new-password">
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm password</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="input" placeholder="Repeat your password" required autocomplete="new-password">
            </div>

            <button type="submit" class="btn btn-light btn-block">Create account</button>
        </form>

        <p class="auth-foot">Already have an account? <a href="{{ route('login') }}">Log in</a></p>
    </div>
</div>
@endsection
