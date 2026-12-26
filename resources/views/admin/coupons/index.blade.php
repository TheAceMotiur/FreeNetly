@extends('layouts.admin')

@section('title', 'Promo codes')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Promo codes.</h1>
        <p>Customers enter a promo code in the cart to get a discount.</p>
    </div>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $coupons->count() }}</b>
        <span>All codes</span>
    </div>
    <div class="mini-stat">
        <b>{{ $activeCount }}</b>
        <span>Active</span>
    </div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">New promo code</span>

    <form method="POST" action="{{ route('admin.coupons.store') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="code">Code</label>
                <input class="input" id="code" name="code" type="text" value="{{ old('code') }}" placeholder="SAVE10" required maxlength="50" style="text-transform: uppercase;">
                <p class="hint">Letters, numbers, hyphens and underscores only.</p>
                @error('code') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="type">Type</label>
                <select class="select" id="type" name="type">
                    @foreach (['percent' => 'Percent off', 'fixed' => 'Fixed amount off'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('type', 'percent') === $value)>{{ $label }}</option>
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
                <label for="min_total">Minimum order (optional)</label>
                <input class="input" id="min_total" name="min_total" type="number" step="0.01" min="0" value="{{ old('min_total') }}" placeholder="No minimum">
                @error('min_total') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="expires_at">Expires on (optional)</label>
                <input class="input" id="expires_at" name="expires_at" type="date" value="{{ old('expires_at') }}">
                @error('expires_at') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="max_uses">Maximum uses (optional)</label>
                <input class="input" id="max_uses" name="max_uses" type="number" min="1" value="{{ old('max_uses') }}" placeholder="Unlimited">
                @error('max_uses') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="is_active" value="1" @checked(old('is_active', true))> Active
                </label>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Create promo code</button>
        </div>
    </form>
</div>

@if ($coupons->isEmpty())
    <div class="card empty">No promo codes yet.</div>
@else
    <div class="table-wrap">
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
                @foreach ($coupons as $coupon)
                    <tr>
                        <td class="num" style="font-size: 14px;">{{ $coupon->code }}</td>
                        <td>{{ $coupon->valueLabel() }}</td>
                        <td class="num muted">{{ $coupon->min_total !== null ? '$'.number_format((float) $coupon->min_total, 2) : '—' }}</td>
                        <td class="num muted">{{ $coupon->expires_at?->format('M j, Y') ?? '—' }}</td>
                        <td class="num muted">{{ $coupon->used_count }}{{ $coupon->max_uses !== null ? ' / '.$coupon->max_uses : '' }}</td>
                        <td>
                            @if ($coupon->is_active)
                                <span class="badge badge-active">Active</span>
                            @else
                                <span class="badge badge-cancelled">Inactive</span>
                            @endif
                        </td>
                        <td>
                            <div class="actions">
                                <form method="POST" action="{{ route('admin.coupons.toggle', $coupon) }}">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="btn btn-outline btn-sm">{{ $coupon->is_active ? 'Disable' : 'Enable' }}</button>
                                </form>
                                <form method="POST" action="{{ route('admin.coupons.destroy', $coupon) }}" onsubmit="return confirm('Delete promo code {{ $coupon->code }}?');">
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
