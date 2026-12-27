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
                    @if ($user->hasTotp())
                        Two-step login is <b>on with your authenticator app</b>. Each time you log in, enter the 6-digit code from the app or a backup code.
                    @elseif ($user->isStaff())
                        Staff accounts always use a login code. We email you a 6-digit code each time you log in. Add an authenticator app below to use codes from your phone instead.
                    @elseif ($user->two_factor_login)
                        Two-step login is <b>on</b>. After you enter your password, we email you a new 6-digit code.
                    @else
                        Two-step login is <b>off</b>. Turn on the email code, or add an authenticator app below.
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
                        <p class="hint" style="margin-top: 8px;">Email every time. No app needed.</p>
                    </form>
                @endunless

                <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 22px 0;">

                <span class="eyebrow">Authenticator app</span>
                <h3 style="margin-top: 10px; font-size: 18px;">{{ $user->hasTotp() ? 'Your app is on' : 'Use codes from your phone' }}</h3>

                @if (count($backupCodes ?? []) > 0)
                    <div class="card" style="margin-top: 14px; border-color: rgba(250, 204, 21, 0.45);">
                        <div class="cell-title">Save these backup codes now</div>
                        <p class="hint" style="margin-top: 6px;">Each code works one time if you lose your phone. They are shown only this once.</p>
                        <div class="mono" style="margin-top: 10px; line-height: 1.9; columns: 2;">
                            @foreach ($backupCodes as $code)
                                <div>{{ $code }}</div>
                            @endforeach
                        </div>
                    </div>
                @endif

                @if ($user->hasTotp())
                    <p class="hint" style="margin-top: 12px;">
                        Backup codes left: <b>{{ count($user->two_factor_backup_codes ?? []) }}</b>.
                    </p>

                    <form method="POST" action="{{ route('profile.totp.backup-codes') }}" style="margin-top: 14px;">
                        @csrf
                        <div class="field">
                            <label for="totp_backup_password">Current password</label>
                            <input id="totp_backup_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline btn-sm">New backup codes</button>
                        </div>
                    </form>

                    <form method="POST" action="{{ route('profile.totp.disable') }}" style="margin-top: 14px;" onsubmit="return confirm('Turn off the authenticator app for your account?');">
                        @csrf
                        <div class="field">
                            <label for="totp_disable_password">Current password</label>
                            <input id="totp_disable_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline btn-sm">Turn off authenticator app</button>
                        </div>
                    </form>
                @elseif ($user->two_factor_secret)
                    @php
                        $otpauth = \App\Support\TwoFactor::otpauthUrl($user, $user->two_factor_secret);
                    @endphp
                    <p class="hint" style="margin-top: 12px;">Add this key to Google Authenticator, Aegis, 1Password or another authenticator app. Then enter the 6-digit code to turn it on.</p>
                    <div class="card" style="margin-top: 12px;">
                        <span class="eyebrow">Setup key</span>
                        <div class="mono" style="margin-top: 8px; font-size: 16px; letter-spacing: 1px; word-break: break-all;">{{ $user->two_factor_secret }}</div>
                        <p class="hint" style="margin-top: 10px;">
                            <a href="{{ $otpauth }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Open in your authenticator app</a>
                            (works on a phone with the app installed).
                        </p>
                    </div>

                    <form method="POST" action="{{ route('profile.totp.confirm') }}" style="margin-top: 14px;">
                        @csrf
                        <div class="field">
                            <label for="totp_code">6-digit code from the app</label>
                            <input id="totp_code" type="text" name="code" class="input" required maxlength="6" inputmode="numeric" autocomplete="one-time-code" placeholder="123456">
                            @error('code') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-light btn-sm">Turn on authenticator app</button>
                        </div>
                    </form>
                @else
                    <p class="hint" style="margin-top: 10px;">Get a 6-digit code from an app on your phone. You also get 8 backup codes for when your phone is not with you.</p>
                    <form method="POST" action="{{ route('profile.totp.start') }}" style="margin-top: 14px;">
                        @csrf
                        <div class="field">
                            <label for="totp_start_password">Current password</label>
                            <input id="totp_start_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline btn-sm">Set up authenticator app</button>
                        </div>
                    </form>
                @endif
            </div>

            <div class="card">
                <span class="eyebrow">Privacy</span>
                <h2 style="margin-top: 14px; font-size: 24px;">Your data</h2>
                <p class="hint" style="margin-top: 10px;">Download a copy of your account, orders, invoices, domains, tickets and credit history as one JSON file.</p>
                <div class="form-actions" style="margin-top: 14px;">
                    <a href="{{ route('profile.export') }}" class="btn btn-outline btn-sm">Download my data</a>
                </div>

                <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 22px 0;">

                @if ($user->anonymized_at)
                    <p class="hint">This account was deleted.</p>
                @elseif ($user->deletion_requested_at)
                    <p class="hint" style="margin-top: 6px;">Your delete request from {{ $user->deletion_requested_at->format('M j, Y') }} is waiting for our team. Download your data before the account is deleted.</p>
                    <form method="POST" action="{{ route('profile.delete-cancel') }}" style="margin-top: 14px;">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">Cancel delete request</button>
                    </form>
                @else
                    <span class="eyebrow">Delete account</span>
                    <p class="hint" style="margin-top: 8px;">Ask us to delete your account and personal data. Open services close and invoices stay for the books. Staff handle the delete by hand.</p>
                    <form method="POST" action="{{ route('profile.delete-request') }}" style="margin-top: 14px;" onsubmit="return confirm('Ask us to delete your account? Open services close and this cannot be undone.');">
                        @csrf
                        <div class="field">
                            <label for="delete_password">Current password</label>
                            <input id="delete_password" type="password" name="current_password" class="input" required autocomplete="current-password">
                        </div>
                        <div class="form-actions">
                            <button type="submit" class="btn btn-outline btn-sm">Request account deletion</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    </div>
</section>
@endsection
