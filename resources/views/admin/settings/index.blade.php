@extends('layouts.admin')

@section('title', 'Settings')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Settings.</h1>
        <p>Email delivery and the address that gets admin alerts.</p>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Email delivery</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Mail settings</h2>
    <p class="hint" style="margin-top: 10px;">
        Order, invoice and ticket emails use these settings. Leave the mailer on "Log" until your mailbox details are ready: emails are then written to the Laravel log file only.
    </p>

    <form method="POST" action="{{ route('admin.settings.update') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="mailer">Mailer</label>
                <select class="select" id="mailer" name="mailer">
                    <option value="log" @selected(old('mailer', $mail['mailer']) === 'log')>Log (write to file, do not send)</option>
                    <option value="smtp" @selected(old('mailer', $mail['mailer']) === 'smtp')>SMTP (send through your mail server)</option>
                </select>
                @error('mailer') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="encryption">Encryption</label>
                <select class="select" id="encryption" name="encryption">
                    @foreach (['tls' => 'TLS (usually port 587)', 'ssl' => 'SSL (usually port 465)', 'none' => 'None'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('encryption', $mail['encryption']) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('encryption') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="host">SMTP host</label>
                <input class="input" id="host" name="host" type="text" value="{{ old('host', $mail['host']) }}" placeholder="smtp.example.com">
                @error('host') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="port">SMTP port</label>
                <input class="input" id="port" name="port" type="number" min="1" max="65535" value="{{ old('port', $mail['port']) }}" placeholder="587">
                @error('port') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="username">SMTP username</label>
                <input class="input" id="username" name="username" type="text" value="{{ old('username', $mail['username']) }}" placeholder="you@example.com" autocomplete="off">
                @error('username') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="password">SMTP password</label>
                <input class="input" id="password" name="password" type="password" placeholder="{{ $mail['has_password'] ? 'Saved — leave empty to keep it' : '' }}" autocomplete="new-password">
                @error('password') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="from_address">From address</label>
                <input class="input" id="from_address" name="from_address" type="email" value="{{ old('from_address', $mail['from_address']) }}" placeholder="hello@onenetly.com">
                @error('from_address') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="from_name">From name</label>
                <input class="input" id="from_name" name="from_name" type="text" value="{{ old('from_name', $mail['from_name']) }}" placeholder="OneNetly">
                @error('from_name') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label for="admin_email">Admin alert email</label>
                <input class="input" id="admin_email" name="admin_email" type="email" value="{{ old('admin_email', $adminEmail) }}" placeholder="you@example.com">
                <p class="hint">New orders and new ticket messages go to this address.</p>
                @error('admin_email') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save email settings</button>
        </div>
    </form>
</div>

<div class="card">
    <span class="eyebrow">Check</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Send a test email</h2>
    <p class="hint" style="margin-top: 10px;">Save your settings first, then send a test to check the connection.</p>

    <form method="POST" action="{{ route('admin.settings.test') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field full">
                <label for="test_to">Send to</label>
                <input class="input" id="test_to" name="to" type="email" value="{{ old('to', $adminEmail) }}" placeholder="you@example.com">
                @error('to') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-outline">Send test email</button>
        </div>
    </form>
</div>
@endsection
