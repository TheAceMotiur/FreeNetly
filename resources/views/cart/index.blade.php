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
        @if (empty($cart['domains']) && empty($cart['plans']))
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
                </div>

                <aside class="card">
                    <span class="eyebrow">Summary</span>

                    @if ($coupon)
                        <div style="margin-top: 16px; padding: 12px 14px; border: 1px solid var(--border-soft); border-radius: 12px;">
                            <div style="font-size: 14px;">Code <b class="mono">{{ $coupon->code }}</b> applied</div>
                            <div class="hint" style="margin-top: 4px;">You save ${{ number_format($discount, 2) }}.</div>
                            <form method="POST" action="{{ route('cart.coupon.remove') }}" style="margin-top: 10px;">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn btn-outline btn-sm">Remove code</button>
                            </form>
                        </div>
                    @else
                        <form method="POST" action="{{ route('cart.coupon.apply') }}" style="margin-top: 16px;">
                            @csrf
                            <div class="field" style="margin-bottom: 10px;">
                                <label for="coupon_code">Promo code</label>
                                <input id="coupon_code" type="text" name="code" class="input" placeholder="SAVE10" maxlength="50" style="text-transform: uppercase;">
                            </div>
                            <button type="submit" class="btn btn-outline btn-sm">Apply code</button>
                        </form>
                    @endif

                    <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px; margin-top: 16px; padding-top: 12px; border-top: 1px solid var(--border-soft);">
                        <span class="muted">Subtotal</span>
                        <span class="mono">${{ number_format($subtotal, 2) }}</span>
                    </div>
                    @if ($discount > 0)
                        <div style="display: flex; justify-content: space-between; padding: 6px 0; font-size: 14px;">
                            <span class="muted">Discount</span>
                            <span class="mono">-${{ number_format($discount, 2) }}</span>
                        </div>
                    @endif
                    <div style="display: flex; justify-content: space-between; align-items: baseline; margin-top: 10px; padding-top: 14px; border-top: 1px solid var(--border-soft);">
                        <span class="muted" style="font-size: 14px;">Total due today</span>
                        <span class="mono" style="font-size: 22px;">${{ number_format($total, 2) }}</span>
                    </div>

                    @auth
                        <a href="{{ route('cart.checkout') }}" class="btn btn-light btn-block" style="margin-top: 22px;">Go to checkout</a>
                    @else
                        <a href="{{ route('login') }}" class="btn btn-light btn-block" style="margin-top: 22px;">Log in to checkout</a>
                        <p class="hint" style="margin-top: 12px;">Your cart is saved. Log in or create an account to finish the order.</p>
                    @endauth
                </aside>
            </div>
        @endif
    </div>
</section>
@endsection
