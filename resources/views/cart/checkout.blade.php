@extends('layouts.app')

@section('title', 'Checkout')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Checkout</span>
        <h1>Finish your order.</h1>
        <p>We create one invoice for all items in your cart.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($errors->any())
            <div class="alert alert-error" role="alert">
                <div>
                    @foreach ($errors->all() as $error)
                        <div>{{ $error }}</div>
                    @endforeach
                </div>
            </div>
        @endif

        <form id="promo-form" method="POST" action="{{ route('cart.coupon.apply') }}" style="display: none;">
            @csrf
        </form>
        <form id="promo-remove-form" method="POST" action="{{ route('cart.coupon.remove') }}" style="display: none;">
            @csrf
        </form>

        <form method="POST" action="{{ route('cart.place') }}" class="grid" style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); align-items: start;">
            @csrf

            <div class="card">
                @if ($guest)
                    <span class="eyebrow">Create your account</span>
                    <p class="hint" style="margin-top: 10px;">You can check out as a guest. We create your OneNetly account in the same step. Already have an account? <a href="{{ route('login') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Log in</a> first and your cart stays in place.</p>

                    <div class="form-grid" style="margin-top: 16px;">
                        <div class="field full">
                            <label for="name">Full name</label>
                            <input id="name" type="text" name="name" value="{{ old('name') }}" class="input" required maxlength="255" autocomplete="name">
                            @error('name') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="email">Email</label>
                            <input id="email" type="email" name="email" value="{{ old('email') }}" class="input" required maxlength="255" autocomplete="email">
                            @error('email') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="password">Password</label>
                            <input id="password" type="password" name="password" class="input" required autocomplete="new-password" placeholder="At least 8 characters">
                            @error('password') <p class="error-text">{{ $message }}</p> @enderror
                        </div>
                        <div class="field">
                            <label for="password_confirmation">Confirm password</label>
                            <input id="password_confirmation" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                        </div>
                    </div>

                    <hr style="border: 0; border-top: 1px solid var(--border-soft); margin: 22px 0;">
                @endif

                @if ($needsContact)
                    <span class="eyebrow">Registrant contact</span>
                    <p class="hint" style="margin-top: 10px;">The registrar needs these details for your domain names.</p>

                    <div class="form-grid" style="margin-top: 20px;">
                        <div class="field">
                            <label for="contact_name">Full name</label>
                            <input id="contact_name" type="text" name="contact_name" value="{{ old('contact_name', auth()->user()?->name) }}" class="input" required maxlength="100">
                        </div>
                        <div class="field">
                            <label for="contact_email">Email</label>
                            <input id="contact_email" type="email" name="contact_email" value="{{ old('contact_email', auth()->user()?->email) }}" class="input" required maxlength="190">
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
                @else
                    <span class="eyebrow">Hosting order</span>
                    <p class="muted" style="margin-top: 14px;">No registrant details are needed for hosting. We create a pending invoice and our team confirms your order.</p>
                @endif

                <div class="form-actions" style="margin-top: 22px;">
                    <button type="submit" class="btn btn-light">Place order</button>
                    <a href="{{ route('cart.index') }}" class="btn btn-outline">Back to cart</a>
                </div>

                <p class="hint" style="margin-top: 14px;">The order stays pending until an administrator confirms payment. Domain names are reserved for you right away.</p>
            </div>

            <aside class="card">
                <span class="eyebrow">Order summary</span>

                <div style="margin-top: 16px;">
                    @foreach ($cart['domains'] as $item)
                        <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; font-size: 14px;">
                            <span>{{ $item['full'] }} <span class="muted">· {{ $item['years'] }} yr</span></span>
                            <span class="mono">${{ number_format($item['price'] * $item['years'], 2) }}</span>
                        </div>
                    @endforeach

                    @foreach ($cart['plans'] as $item)
                        <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; font-size: 14px;">
                            <span>{{ $item['plan_name'] }} <span class="muted">· {{ $item['domain'] }} · monthly</span></span>
                            <span class="mono">${{ number_format($item['price'], 2) }}</span>
                        </div>
                    @endforeach

                    @foreach ($cart['addons'] ?? [] as $item)
                        <div style="display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; font-size: 14px;">
                            <span>{{ $item['name'] }} <span class="muted">· one-time extra</span></span>
                            <span class="mono">${{ number_format($item['price'], 2) }}</span>
                        </div>
                    @endforeach
                </div>

                <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; margin-top: 14px; padding-top: 12px; border-top: 1px solid var(--border-soft);">
                    <span class="muted">Subtotal</span>
                    <span class="mono">${{ number_format($subtotal, 2) }}</span>
                </div>
                @if ($discount > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">Discount ({{ $coupon?->code }})</span>
                        <span class="mono">-${{ number_format($discount, 2) }}</span>
                    </div>
                @endif
                @if (($tax ?? 0) > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">{{ $taxLabel }} ({{ rtrim(rtrim(number_format($taxRate, 2, '.', ''), '0'), '.') }}%)</span>
                        <span class="mono">${{ number_format($tax, 2) }}</span>
                    </div>
                @endif
                @if (($creditUse ?? 0) > 0)
                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                        <span class="muted">Account credit</span>
                        <span class="mono">-${{ number_format($creditUse, 2) }}</span>
                    </div>
                @endif
                <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 10px; padding-top: 14px; border-top: 1px solid var(--border-soft);">
                    <span class="muted" style="font-size: 14px;">Total</span>
                    <span class="mono" style="font-size: 22px;">${{ number_format($payable ?? $total, 2) }}</span>
                </div>
                @if (($credit ?? 0) > 0)
                    <p class="hint" style="margin-top: 8px;">Your ${{ number_format($credit, 2) }} account credit comes off this invoice when you place the order.</p>
                @endif

                <div style="margin-top: 16px;">
                    @if ($coupon)
                        <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                            <span class="hint"><b>{{ $coupon->code }}</b> applied ({{ $coupon->label() }} off) · You save <b>${{ number_format($discount, 2) }}</b></span>
                            <button type="submit" form="promo-remove-form" class="btn btn-outline btn-sm">Remove</button>
                        </div>
                    @else
                        <label for="coupon_code" class="eyebrow">Promo code</label>
                        <div style="display: flex; gap: 8px; margin-top: 8px;">
                            <input id="coupon_code" form="promo-form" type="text" name="code" value="{{ old('code') }}" class="input" maxlength="64" placeholder="Enter code" required autocomplete="off" style="text-transform: uppercase;">
                            <button type="submit" form="promo-form" class="btn btn-outline btn-sm">Apply</button>
                        </div>
                        @error('code') <p class="error-text">{{ $message }}</p> @enderror
                    @endif
                </div>

                <p class="hint" style="margin-top: 16px;">An invoice is created with this order. You can see it on your invoices page. The total above is the amount due on the invoice.</p>
            </aside>
        </form>
    </div>
</section>
@endsection
