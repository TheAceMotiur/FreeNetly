@extends('layouts.app')

@section('title', 'Your cart')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Cart</span>
        <h1>Your cart.</h1>
        <p>Check your items, then go to checkout. Orders stay pending until our team confirms payment.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if (empty($cart['domains']) && empty($cart['plans']) && empty($cart['addons']))
            <div class="card empty">
                Your cart is empty.
                <a href="{{ route('hosting.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Pick a hosting plan</a>
                or
                <a href="{{ route('domains.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">find a domain</a>.
            </div>
        @else
            <div class="grid" style="grid-template-columns: minmax(0, 1.6fr) minmax(0, 1fr); align-items: start;">
                <div>
                    @if (! empty($cart['domains']))
                        <div class="card" style="margin-bottom: 18px;">
                            <span class="eyebrow">Domains</span>
                            <div class="table-wrap" style="margin-top: 16px;">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Domain</th>
                                            <th>Term</th>
                                            <th>Price</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($cart['domains'] as $item)
                                            <tr>
                                                <td class="cell-title">{{ $item['full'] }}</td>
                                                <td class="num muted">{{ $item['years'] }} year{{ $item['years'] === 1 ? '' : 's' }}</td>
                                                <td class="num">${{ number_format($item['price'] * $item['years'], 2) }}</td>
                                                <td>
                                                    <form method="POST" action="{{ route('cart.domains.remove', $item['full']) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline btn-sm">Remove</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @if (! empty($cart['plans']))
                        <div class="card">
                            <span class="eyebrow">Hosting</span>
                            <div class="table-wrap" style="margin-top: 16px;">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Plan</th>
                                            <th>Domain</th>
                                            <th>Price</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($cart['plans'] as $index => $item)
                                            <tr>
                                                <td class="cell-title">{{ $item['plan_name'] }}</td>
                                                <td class="num muted">{{ $item['domain'] }}</td>
                                                <td class="num">${{ number_format($item['price'], 2) }}/mo</td>
                                                <td>
                                                    <form method="POST" action="{{ route('cart.plans.remove', $index) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline btn-sm">Remove</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    @if (! empty($cart['addons']))
                        <div class="card" style="margin-top: 18px;">
                            <span class="eyebrow">Extras</span>
                            <div class="table-wrap" style="margin-top: 16px;">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Extra</th>
                                            <th>Type</th>
                                            <th>Price</th>
                                            <th></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($cart['addons'] as $item)
                                            <tr>
                                                <td class="cell-title">{{ $item['name'] }}</td>
                                                <td class="num muted">One-time</td>
                                                <td class="num">${{ number_format($item['price'], 2) }}</td>
                                                <td>
                                                    <form method="POST" action="{{ route('cart.addons.remove', $item['addon_id']) }}">
                                                        @csrf
                                                        <button type="submit" class="btn btn-outline btn-sm">Remove</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>

                <aside class="card">
                    <span class="eyebrow">Summary</span>

                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; margin-top: 16px; padding-top: 12px; border-top: 1px solid var(--border-soft);">
                        <span class="muted">Subtotal</span>
                        <span class="mono">${{ number_format($subtotal, 2) }}</span>
                    </div>
                    @if ($discount > 0)
                        <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                            <span class="muted">Discount ({{ $coupon?->code }})</span>
                            <span class="mono">-${{ number_format($discount, 2) }}</span>
                        </div>
                    @endif
                    @if ($tax > 0)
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
                        <span class="muted" style="font-size: 14px;">Total due today</span>
                        <span class="mono" style="font-size: 22px;">${{ number_format($payable ?? $total, 2) }}</span>
                    </div>
                    @if (($credit ?? 0) > 0)
                        <p class="hint" style="margin-top: 8px;">You have ${{ number_format($credit, 2) }} in account credit. We apply it at checkout and it comes off the invoice total.</p>
                    @endif

                    @if ($coupon)
                        <div style="margin-top: 16px;">
                            <div style="display: flex; justify-content: space-between; align-items: center; gap: 10px;">
                                <span class="hint"><b>{{ $coupon->code }}</b> applied ({{ $coupon->label() }} off) · You save <b>${{ number_format($discount, 2) }}</b></span>
                                <form method="POST" action="{{ route('cart.coupon.remove') }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm">Remove</button>
                                </form>
                            </div>
                        </div>
                    @else
                        <form method="POST" action="{{ route('cart.coupon.apply') }}" style="margin-top: 16px;">
                            @csrf
                            <label for="coupon_code" class="eyebrow">Promo code</label>
                            <div style="display: flex; gap: 8px; margin-top: 8px;">
                                <input id="coupon_code" type="text" name="code" value="{{ old('code') }}" class="input" maxlength="64" placeholder="Enter code" required autocomplete="off" style="text-transform: uppercase;">
                                <button type="submit" class="btn btn-outline btn-sm">Apply</button>
                            </div>
                            @error('code') <p class="error-text">{{ $message }}</p> @enderror
                        </form>
                    @endif

                    <form method="POST" action="{{ route('cart.save') }}" style="margin-top: 18px;">
                        @csrf
                        <label for="save_email" class="eyebrow">Save this cart</label>
                        <div style="display: flex; gap: 8px; margin-top: 8px;">
                            <input id="save_email" type="email" name="email" value="{{ old('email', auth()->user()->email ?? '') }}" class="input" placeholder="you@example.com" required maxlength="190" style="flex: 1; min-width: 0;">
                            <button type="submit" class="btn btn-outline btn-sm">Email link</button>
                        </div>
                        <p class="hint" style="margin-top: 6px;">We send one email with a link that brings this cart back on any device.</p>
                    </form>

                    <a href="{{ route('cart.checkout') }}" class="btn btn-light btn-block" style="margin-top: 22px;">Go to checkout</a>
                    @guest
                        <p class="hint" style="margin-top: 12px;">No account yet? You can create one on the checkout page in the same step.</p>
                    @endguest
                </aside>
            </div>
        @endif
    </div>
</section>
@endsection
