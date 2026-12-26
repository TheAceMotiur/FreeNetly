@extends('layouts.app')

@section('title', 'Checkout — '.$full)

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Domain checkout</span>
        <h1>{{ $full }}</h1>
        <p>Add the registrant details for this domain. The registrar needs them to register the name.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if (! empty($notice))
            <div class="alert" role="status">{{ $notice }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <div>
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        <div class="grid" style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); align-items: start;">
            <form method="POST" action="{{ route('domains.buy') }}" class="card">
                @csrf
                <input type="hidden" name="name" value="{{ $name }}">
                <input type="hidden" name="tld" value="{{ $tld }}">

                <span class="eyebrow">Registrant contact</span>

                <div class="form-grid" style="margin-top: 22px;">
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
                        <input id="contact_company" type="text" name="contact_company" value="{{ old('contact_company') }}" class="input" maxlength="100" placeholder="Leave empty for a personal registration">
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

                <div class="form-actions">
                    <button type="submit" class="btn btn-light">Place order</button>
                    <a href="{{ route('domains.index', ['q' => $name]) }}" class="btn btn-outline">Back to search</a>
                </div>

                <p class="hint" style="margin-top: 14px;">The order stays pending until an administrator confirms it. Then we register the domain for {{ $years }} year{{ $years === 1 ? '' : 's' }}.</p>
            </form>

            <aside class="card">
                <span class="eyebrow">Order summary</span>
                <h3 style="margin-top: 18px; font-size: 22px;">{{ $full }}</h3>
                <p class="muted" style="margin-top: 8px; font-size: 14px;">Domain registration · {{ $years }} year{{ $years === 1 ? '' : 's' }}</p>

                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 26px; padding-top: 20px; border-top: 1px solid var(--border-soft);">
                    <span class="muted" style="font-size: 14px;">Total</span>
                    <span class="mono" style="font-size: 22px;">${{ number_format($price * $years, 2) }}</span>
                </div>

                <p class="hint" style="margin-top: 18px;">
                    @if ($registrarConfigured)
                        We register the name at our registrar (ResellerClub) after payment is confirmed. It includes {{ count(config('resellerclub.nameservers', [])) }} nameservers from our DNS.
                    @else
                        The registrar is not connected yet. An administrator registers the domain by hand after confirmation.
                    @endif
                </p>
            </aside>
        </div>
    </div>
</section>
@endsection
