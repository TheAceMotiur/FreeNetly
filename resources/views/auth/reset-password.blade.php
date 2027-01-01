@extends('layouts.app')

@section('title', 'Set a new password')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> FreeNetly</a>
        <h1>Set a new password.</h1>
        <p class="sub">Write your new password twice.</p>

        <form method="POST" action="{{ route('password.store') }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">

            <div class="field">
                <label for="email">Email</label>
                <input id="email" type="email" name="email" value="{{ old('email', $email) }}" class="input" placeholder="you@example.com" required autocomplete="username">
            </div>

            <div class="field">
                <label for="password">New password</label>
                <input id="password" type="password" name="password" class="input" placeholder="At least 8 characters" required autocomplete="new-password">
            </div>

            <div class="field">
                <label for="password_confirmation">Confirm new password</label>
                <input id="password_confirmation" type="password" name="password_confirmation" class="input" placeholder="Repeat your password" required autocomplete="new-password">
            </div>

            <button type="submit" class="btn btn-light btn-block">Save new password</button>
        </form>
    </div>
</div>
@endsection
