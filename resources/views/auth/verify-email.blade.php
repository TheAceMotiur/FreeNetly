@extends('layouts.app')

@section('title', 'Verify your email')

@section('content')
<div class="auth-wrap">
    <div class="auth-card">
        <a href="{{ route('home') }}" class="brand"><span class="brand-mark">/</span> FreeNetly</a>
        <h1>Check your email.</h1>
        <p class="sub">We sent a verification link to <b>{{ $email }}</b>. Open the link to verify your address.</p>

        <p class="hint" style="margin-bottom: 14px;">You need a verified email address before you can place a new order. Domain and hosting notices go to this address too.</p>

        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <button type="submit" class="btn btn-light btn-block">Send the link again</button>
        </form>

        <p class="auth-foot"><a href="{{ route('dashboard') }}">Back to dashboard</a></p>
    </div>
</div>
@endsection
