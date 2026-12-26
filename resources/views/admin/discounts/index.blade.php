@extends('layouts.admin')

@section('title', 'Promo codes')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Promo codes.</h1>
        <p>Polar promo codes work in the OneNetly cart and on the Polar checkout page. Cart promo codes exist only in OneNetly. Both lower the invoice total before payment.</p>
    </div>
</div>

@if (! $configured)
    <div class="card empty">
        Connect Polar first in <a href="{{ route('admin.integrations.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Integrations</a> to add promo codes.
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
                    @error('type') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="value">Value</label>
                    <input class="input" id="value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value') }}" placeholder="10" required>
                    <p class="hint">Percent (1 to 100) or dollar amount.</p>
                    @error('value') <p class="error-text">{{ $message }}</p> @enderror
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
                        <th>Expires</th>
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
                            <td class="num muted">{{ $discount['ends_at'] ? \Illuminate\Support\Carbon::parse($discount['ends_at'])->format('M j, Y') : '—' }}</td>
                            <td class="num muted">{{ $discount['redemptions'] }}{{ $discount['max'] !== null ? ' / '.$discount['max'] : '' }}</td>
                            <td>
                                @if ($discount['active'])
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">Paused</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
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
        <p class="hint" style="margin-top: 12px;">Pausing a code sets its end date to now. Activating it clears the end date, so a code that expired on its own must be checked before you activate it again. Customers can also enter Polar codes in the cart; the use count stays in Polar.</p>
    @endif
@endif

<div class="card" style="margin-top: 28px;">
    <span class="eyebrow">New cart promo code</span>
    <p class="hint" style="margin-top: 8px;">Customers enter this code in the cart or on the checkout page. The discount is taken off the invoice total. A code that covers the full amount marks the invoice paid and starts the order at once. Polar promo codes above also work in the cart. When an invoice already has a promo code, Polar checkout does not accept a second code.</p>

    <form method="POST" action="{{ route('admin.coupons.store') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="local_code">Code</label>
                <input class="input" id="local_code" name="code" type="text" value="{{ old('code') }}" placeholder="WELCOME10" required minlength="3" maxlength="64" style="text-transform: uppercase;">
                <p class="hint">Letters and numbers only.</p>
                @error('code') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="local_type">Type</label>
                <select class="select" id="local_type" name="type">
                    @foreach (['percent' => 'Percent off', 'fixed' => 'Fixed amount off (USD)'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', 'percent') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('type') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="local_value">Value</label>
                <input class="input" id="local_value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value') }}" placeholder="10" required>
                <p class="hint">Percent (1 to 100) or dollar amount.</p>
                @error('value') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="local_min_total">Minimum subtotal (optional)</label>
                <input class="input" id="local_min_total" name="min_total" type="number" step="0.01" min="0" value="{{ old('min_total') }}" placeholder="No minimum">
                @error('min_total') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="local_expires_at">Expires on (optional)</label>
                <input class="input" id="local_expires_at" name="expires_at" type="date" value="{{ old('expires_at') }}">
                @error('expires_at') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="local_max_uses">Maximum uses (optional)</label>
                <input class="input" id="local_max_uses" name="max_uses" type="number" min="1" value="{{ old('max_uses') }}" placeholder="Unlimited">
                @error('max_uses') <p class="error-text">{{ $message }}</p> @enderror
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Create cart promo code</button>
        </div>
    </form>
</div>

@if ($localCoupons->isEmpty())
    <div class="card empty" style="margin-top: 18px;">No cart promo codes yet.</div>
@else
    <div class="table-wrap" style="margin-top: 18px;">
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
@endif
@endsection
