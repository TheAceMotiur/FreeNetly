@extends('layouts.admin')

@section('title', 'Promo codes')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Promo codes.</h1>
        <p>All promo codes live in Polar. Create them here; the same codes work in the OneNetly cart, on the checkout page, and on the Polar checkout page.</p>
    </div>
</div>

@if (! $configured)
    <div class="card empty">
        Connect Polar first in <a href="{{ route('admin.integrations.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Integrations</a> to manage promo codes.
    </div>
@else
    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    <div class="admin-stats">
        <div class="mini-stat">
            <b>{{ count($discounts) }}</b>
            <span>All codes ({{ $environment }})</span>
        </div>
        <div class="mini-stat">
            <b>{{ count(array_filter($discounts, fn ($discount) => $discount['active'])) }}</b>
            <span>Active</span>
        </div>
        <div class="mini-stat">
            <b>{{ collect($discounts)->sum('redemptions') }}</b>
            <span>Total uses</span>
        </div>
    </div>

    <div class="card" style="margin-bottom: 18px;">
        <span class="eyebrow">New promo code</span>

        <form method="POST" action="{{ route('admin.discounts.store') }}" style="margin-top: 18px;">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="code">Code</label>
                    <input class="input" id="code" name="code" type="text" value="{{ old('code') }}" placeholder="SAVE10" required minlength="3" maxlength="64" style="text-transform: uppercase;">
                    <p class="hint">Letters and numbers only.</p>
                    @error('code') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="name">Name (optional)</label>
                    <input class="input" id="name" name="name" type="text" value="{{ old('name') }}" placeholder="Same as code" maxlength="120">
                    @error('name') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="type">Type</label>
                    <select class="select" id="type" name="type">
                        @foreach (['percentage' => 'Percent off', 'fixed' => 'Fixed amount off (USD)'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'percentage') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="hint">Polar cannot change the type after you create the code.</p>
                    @error('type') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="value">Value</label>
                    <input class="input" id="value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value') }}" placeholder="10" required>
                    <p class="hint">Percent (1 to 100) or dollar amount.</p>
                    @error('value') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="starts_at">Starts on (optional)</label>
                    <input class="input" id="starts_at" name="starts_at" type="date" value="{{ old('starts_at') }}">
                    @error('starts_at') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="ends_at">Expires on (optional)</label>
                    <input class="input" id="ends_at" name="ends_at" type="date" value="{{ old('ends_at') }}">
                    @error('ends_at') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="max_redemptions">Maximum uses (optional)</label>
                    <input class="input" id="max_redemptions" name="max_redemptions" type="number" min="1" value="{{ old('max_redemptions') }}" placeholder="Unlimited">
                    @error('max_redemptions') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="max_redemptions_per_customer">Maximum uses per customer (optional)</label>
                    <input class="input" id="max_redemptions_per_customer" name="max_redemptions_per_customer" type="number" min="1" value="{{ old('max_redemptions_per_customer') }}" placeholder="Unlimited">
                    @error('max_redemptions_per_customer') <p class="error-text">{{ $message }}</p> @enderror
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-light">Create promo code</button>
            </div>
        </form>
    </div>

    @if (empty($discounts))
        <div class="card empty">No promo codes in Polar yet.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Discount</th>
                        <th>Products</th>
                        <th>Starts / Ends</th>
                        <th>Uses</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($discounts as $discount)
                        <tr>
                            <td class="num" style="font-size: 14px;">{{ $discount['code'] !== '' ? $discount['code'] : '—' }}</td>
                            <td>{{ $discount['name'] }}</td>
                            <td>{{ $discount['label'] }}</td>
                            <td class="muted" style="font-size: 13px;">{{ empty($discount['product_names']) ? 'All products' : 'Limited: '.implode(', ', $discount['product_names']).' (Polar page only)' }}</td>
                            <td class="num muted">
                                {{ $discount['starts_date'] ? \Illuminate\Support\Carbon::parse($discount['starts_date'])->format('M j, Y') : 'Any' }}
                                –
                                {{ $discount['ends_at'] ? \Illuminate\Support\Carbon::parse($discount['ends_at'])->format('M j, Y') : 'Never' }}
                            </td>
                            <td class="num muted">
                                {{ $discount['redemptions'] }}{{ $discount['max'] !== null ? ' / '.$discount['max'] : '' }}
                                @if ($discount['max_per_customer'] !== null)
                                    <br><span style="font-size: 12px;">max {{ $discount['max_per_customer'] }} per customer</span>
                                @endif
                            </td>
                            <td>
                                @if ($discount['active'])
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">Paused / Ended</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('admin.discounts.edit', $discount['id']) }}" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="POST" action="{{ route('admin.discounts.update', $discount['id']) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $discount['active'] ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-outline btn-sm">{{ $discount['active'] ? 'Pause' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.discounts.destroy', $discount['id']) }}" onsubmit="return confirm('Delete promo code {{ $discount['code'] }} in Polar?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top: 12px;">Pausing a code sets its end date to now. Activating it clears the end date, so a code that expired on its own must be checked before you activate it again. When an invoice already has a promo code, Polar checkout does not accept a second code. Codes limited to some products in Polar work only on the Polar payment page, not in the cart.</p>
    @endif
@endif

@if ($localCoupons->isNotEmpty())
    <div style="margin-top: 34px;">
        <span class="eyebrow">Old cart-only codes</span>
        <p class="hint" style="margin-top: 8px;">These codes are saved in OneNetly, not in Polar. The cart still accepts them. Create new codes above so they work in Polar too.</p>
        <div class="table-wrap" style="margin-top: 14px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Discount</th>
                        <th>Minimum</th>
                        <th>Expires</th>
                        <th>Uses</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($localCoupons as $localCoupon)
                        <tr>
                            <td class="num" style="font-size: 14px;">{{ $localCoupon->code }}</td>
                            <td>{{ $localCoupon->label() }}</td>
                            <td class="num muted">{{ $localCoupon->min_total !== null ? '$'.number_format((float) $localCoupon->min_total, 2) : '—' }}</td>
                            <td class="num muted">{{ $localCoupon->expires_at?->format('M j, Y') ?? '—' }}</td>
                            <td class="num muted">{{ $localCoupon->used_count }}{{ $localCoupon->max_uses !== null ? ' / '.$localCoupon->max_uses : '' }}</td>
                            <td>
                                @if ($localCoupon->is_active && ! $localCoupon->isExpired() && ! $localCoupon->isExhausted())
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">{{ $localCoupon->is_active ? 'Ended' : 'Paused' }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <form method="POST" action="{{ route('admin.coupons.update', $localCoupon) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $localCoupon->is_active ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-outline btn-sm">{{ $localCoupon->is_active ? 'Pause' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.coupons.destroy', $localCoupon) }}" onsubmit="return confirm('Delete cart promo code {{ $localCoupon->code }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
@endsection
