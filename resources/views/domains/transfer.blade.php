@extends('layouts.app')

@section('title', 'Transfer a domain in')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Domains</span>
        <h1>Transfer a domain to FreeNetly.</h1>
        <p>Move a domain you own from another registrar. The transfer adds one year and can take up to 5 days.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div style="max-width: 820px;">
            @if ($errors->any())
                <div class="alert alert-error" role="alert">
                    <div>
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="card">
                <span class="eyebrow">Before you start</span>
                <p class="hint" style="margin-top: 10px;">Unlock the domain at your current registrar and keep the transfer approval email ready. The domain must be at least 60 days old.</p>
            </div>

            <form method="POST" action="{{ route('domains.transfer.store') }}" class="card" style="margin-top: 18px;">
                @csrf

                <span class="eyebrow">Domain</span>
                <div class="form-grid" style="margin-top: 16px;">
                    <div class="field">
                        <label for="name">Domain name</label>
                        <input id="name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="63" placeholder="yourname" autocomplete="off">
                        @error('name') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field">
                        <label for="tld">Extension</label>
                        <select id="tld" name="tld" class="select" required>
                            @foreach ($tlds as $tld => $info)
                                <option value="{{ $tld }}" @selected(old('tld', 'com') === $tld) class="mono">.{{ $tld }} — ${{ number_format((float) ($info['transfer_price'] ?? $info['price']), 2) }}/year</option>
                            @endforeach
                        </select>
                        @error('tld') <p class="error-text">{{ $message }}</p> @enderror
                    </div>
                    <div class="field full">
                        <label for="auth_code">Transfer code (EPP code, optional now)</label>
                        <input id="auth_code" type="text" name="auth_code" value="{{ old('auth_code') }}" class="input" maxlength="100" autocomplete="off" placeholder="From your current registrar">
                        <p class="hint">Some extensions need the code to start. You can also add it later from your dashboard.</p>
                    </div>
                </div>

                <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 22px 0;">
                <span class="eyebrow">Registrant contact</span>
                <p class="hint" style="margin-top: 10px;">The registrar needs these details for the domain.</p>

                <div class="form-grid" style="margin-top: 16px;">
                    <div class="field">
                        <label for="contact_name">Full name</label>
                        <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', auth()->user()->name) }}" class="input" required maxlength="100">
                    </div>
                    <div class="field">
                        <label for="contact_email">Email</label>
                        <input id="contact_email" type="email" name="contact_email" value="{{ old('contact_email', auth()->user()->email) }}" class="input" required maxlength="190">
                    </div>
                    <div class="field full">
                        <label for="contact_company">Company (optional)</label>
                        <input id="contact_company" type="text" name="contact_company" value="{{ old('contact_company') }}" class="input" maxlength="100">
                    </div>
                    <div class="field full">
                        <label for="contact_address">Address</label>
                        <input id="contact_address" type="text" name="contact_address" value="{{ old('contact_address') }}" class="input" required maxlength="64" placeholder="Street and number">
                    </div>
                    <div class="field">
                        <label for="contact_city">City</label>
                        <input id="contact_city" type="text" name="contact_city" value="{{ old('contact_city') }}" class="input" required maxlength="64">
                    </div>
                    <div class="field">
                        <label for="contact_state">State or region</label>
                        <input id="contact_state" type="text" name="contact_state" value="{{ old('contact_state') }}" class="input" required maxlength="64" placeholder="Write N/A if not used">
                    </div>
                    <div class="field">
                        <label for="contact_postal_code">Postal code</label>
                        <input id="contact_postal_code" type="text" name="contact_postal_code" value="{{ old('contact_postal_code') }}" class="input" required maxlength="16">
                    </div>
                    <div class="field">
                        <label for="contact_country">Country code</label>
                        <input id="contact_country" type="text" name="contact_country" value="{{ old('contact_country') }}" class="input" required maxlength="2" placeholder="Two letters, e.g. US" style="text-transform: uppercase;">
                    </div>
                    <div class="field">
                        <label for="contact_phone_cc">Phone country code</label>
                        <input id="contact_phone_cc" type="text" name="contact_phone_cc" value="{{ old('contact_phone_cc') }}" class="input" required maxlength="3" placeholder="e.g. 1" inputmode="numeric">
                    </div>
                    <div class="field">
                        <label for="contact_phone">Phone number</label>
                        <input id="contact_phone" type="text" name="contact_phone" value="{{ old('contact_phone') }}" class="input" required maxlength="15" placeholder="Digits only" inputmode="numeric">
                    </div>
                </div>

                <div class="form-actions" style="margin-top: 22px;">
                    <button type="submit" class="btn btn-light">Create transfer invoice</button>
                    <a href="{{ route('dashboard') }}" class="btn btn-outline">Back to dashboard</a>
                </div>
                <p class="hint" style="margin-top: 14px;">We create an invoice for one year at the normal price. The transfer starts at the registrar when you pay the invoice.</p>
            </form>
        </div>
    </div>
</section>
@endsection
