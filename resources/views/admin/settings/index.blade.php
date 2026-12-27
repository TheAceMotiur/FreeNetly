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

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Business &amp; billing</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Invoices, tax and automation</h2>
    <p class="hint" style="margin-top: 10px;">These details show on every invoice. Tax is added after the discount. Leave the tax rate at 0 to turn tax off.</p>

    <form method="POST" action="{{ route('admin.settings.business') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="business_name">Business name</label>
                <input class="input" id="business_name" name="business_name" type="text" value="{{ old('business_name', $business['name']) }}" maxlength="150">
            </div>
            <div class="field">
                <label for="business_email">Business email on invoices</label>
                <input class="input" id="business_email" name="business_email" type="email" value="{{ old('business_email', $business['email']) }}" maxlength="190">
            </div>
            <div class="field full">
                <label for="business_address">Business address</label>
                <textarea class="input" id="business_address" name="business_address" rows="2" maxlength="500">{{ old('business_address', $business['address']) }}</textarea>
            </div>
            <div class="field">
                <label for="business_tax_number">Business tax number (VAT / GST, optional)</label>
                <input class="input" id="business_tax_number" name="business_tax_number" type="text" value="{{ old('business_tax_number', $business['tax_number']) }}" maxlength="80">
            </div>
            <div class="field">
                <label for="tax_label">Tax label</label>
                <input class="input" id="tax_label" name="tax_label" type="text" value="{{ old('tax_label', $tax['label']) }}" maxlength="30" placeholder="Tax, VAT or GST">
            </div>
            <div class="field">
                <label for="tax_rate">Tax rate (%)</label>
                <input class="input" id="tax_rate" name="tax_rate" type="number" step="0.01" min="0" max="50" value="{{ old('tax_rate', $tax['rate']) }}">
                <p class="hint">0 turns tax off. Prices stay as shown; tax is added on top at checkout and on renewal invoices.</p>
            </div>
            <div class="field">
                <label for="referral_reward">Referral credit value (USD)</label>
                <input class="input" id="referral_reward" name="referral_reward" type="number" step="0.01" min="0" max="500" value="{{ old('referral_reward', $referralReward) }}">
                <p class="hint">Account credit a customer gets when a friend places a first paid order. The credit comes off their next invoice. 0 turns rewards off.</p>
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="auto_suspend_overdue" value="1" @checked(old('auto_suspend_overdue', $autoSuspend))>
                    Suspend hosting automatically on day 7 of an unpaid renewal invoice
                </label>
                <p class="hint">When it is off, overdue customers still get notices on day 1, 3 and 7, but no service is suspended. A paid invoice turns the service back on.</p>
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="staff_digest" value="1" @checked(old('staff_digest', $staffDigest ?? true))>
                    Send the daily staff digest email
                </label>
                <p class="hint">One email each morning to admins, support and billing staff: new tickets, paid orders, stuck payments, refund requests and open domain transfers.</p>
            </div>
            <div class="field">
                <label for="sla_hours_high">Reply time for high priority tickets (hours)</label>
                <input class="input" id="sla_hours_high" name="sla_hours_high" type="number" min="1" max="720" value="{{ old('sla_hours_high', $sla['high'] ?? 8) }}">
                <p class="hint">Customers see the reply due time on their ticket. Staff get an alert when a ticket passes it without a reply.</p>
            </div>
            <div class="field">
                <label for="sla_hours_normal">Reply time for normal priority tickets (hours)</label>
                <input class="input" id="sla_hours_normal" name="sla_hours_normal" type="number" min="1" max="720" value="{{ old('sla_hours_normal', $sla['normal'] ?? 24) }}">
            </div>
            <div class="field">
                <label for="sla_hours_low">Reply time for low priority tickets (hours)</label>
                <input class="input" id="sla_hours_low" name="sla_hours_low" type="number" min="1" max="720" value="{{ old('sla_hours_low', $sla['low'] ?? 48) }}">
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save business settings</button>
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
