@extends('layouts.app')

@section('title', 'Profile')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Account</span>
        <h1>Your profile.</h1>
        <p>Change your name, email and password.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); align-items: start;">
            <div class="card">
                <span class="eyebrow">Details</span>
                <h2 style="margin-top: 14px; font-size: 24px;">Profile</h2>

                <form method="POST" action="{{ route('profile.update') }}" style="margin-top: 18px;">
                    @csrf
                    @method('PATCH')

                    <div class="field">
                        <label for="name">Name</label>
                        <input id="name" type="text" name="name" value="{{ old('name', $user->name) }}" class="input" required maxlength="255" autocomplete="name">
                        @error('name') <p class="error-text">{{ $message }}</p> @enderror
                    </div>

                    <div class="field">
                        <label for="email">Email</label>
                        <input id="email" type="email" name="email" value="{{ old('email', $user->email) }}" class="input" required maxlength="255" autocomplete="email">
                        @error('email') <p class="error-text">{{ $message }}</p> @enderror
                        <p class="hint" style="margin-top: 6px;">If you change your email, we send a verification link to the new address. Verify it before your next order.</p>
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-light">Save profile</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <span class="eyebrow">Security</span>
                <h2 style="margin-top: 14px; font-size: 24px;">Change password</h2>

                <form method="POST" action="{{ route('profile.password') }}" style="margin-top: 18px;">
                    @csrf
                    @method('PUT')

                    <div class="field">
                        <label for="current_password">Current password</label>
                        <input id="current_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                        @error('current_password') <p class="error-text">{{ $message }}</p> @enderror
                    </div>

                    <div class="field">
                        <label for="password">New password</label>
                        <input id="password" type="password" name="password" class="input" required autocomplete="new-password" placeholder="At least 8 characters">
                        @error('password') <p class="error-text">{{ $message }}</p> @enderror
                    </div>

                    <div class="field">
                        <label for="password_confirmation">Confirm new password</label>
                        <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                    </div>

                    <div class="form-actions">
                        <button type="submit" class="btn btn-light">Change password</button>
                    </div>
                </form>
            </div>

            <div class="card">
                <span class="eyebrow">Security</span>
                <h2 style="margin-top: 14px; font-size: 24px;">Two-step login</h2>
                <p class="hint" style="margin-top: 10px;">
                    @if ($user->isStaff())
                        Staff accounts always use a login code. We email you a 6-digit code each time you log in.
                    @elseif ($user->two_factor_login)
                        Two-step login is <b>on</b>. After you enter your password, we email you a new 6-digit code.
                    @else
                        Two-step login is <b>off</b>. Turn it on to get a 6-digit email code each time you log in.
                    @endif
                </p>

                @unless ($user->isStaff())
                    <form method="POST" action="{{ route('profile.two-factor') }}" style="margin-top: 16px;">
                        @csrf
                        @method('PUT')
                        <div class="field">
                            <label for="two_factor_password">Current password</label>
                            <input id="two_factor_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                            @error('current_password') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn {{ $user->two_factor_login ? 'btn-outline' : 'btn-light' }}">{{ $user->two_factor_login ? 'Turn off two-step login' : 'Turn on two-step login' }}</button>
                        </div>
                    </form>
                @endunless
            </div>
        </div>
    </div>
</section>
@endsection
