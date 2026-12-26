@extends('layouts.admin')

@section('title', 'Edit promo code')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Polar · {{ $environment }}</span>
        <h1>Edit promo code.</h1>
        <p>Changes are saved in Polar. The cart reads the code from Polar, so the new value, dates and limits apply at once.</p>
    </div>
</div>

<div class="card" style="max-width: 820px;">
    <form method="POST" action="{{ route('admin.discounts.details', $discount['id']) }}" style="margin-top: 4px;">
        @csrf
        @method('PATCH')
        <input type="hidden" name="type" value="{{ $discount['type'] }}">

        <div class="form-grid">
            <div class="field">
                <label for="code">Code</label>
                <input class="input" id="code" name="code" type="text" value="{{ old('code', $discount['code']) }}" required minlength="3" maxlength="64" style="text-transform: uppercase;">
                <p class="hint">Letters and numbers only.</p>
                @error('code') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="name">Name</label>
                <input class="input" id="name" name="name" type="text" value="{{ old('name', $discount['name']) }}" maxlength="120">
                @error('name') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="value">Value ({{ $discount['type'] === 'percentage' ? 'percent' : 'USD' }})</label>
                <input class="input" id="value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value', $discount['value']) }}" required>
                <p class="hint">Polar does not let you change the type ({{ $discount['type'] === 'percentage' ? 'percent off' : 'fixed amount off' }}) after creation.</p>
                @error('value') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="starts_at">Starts on (optional)</label>
                <input class="input" id="starts_at" name="starts_at" type="date" value="{{ old('starts_at', $discount['starts_date']) }}">
                @error('starts_at') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="ends_at">Expires on (optional)</label>
                <input class="input" id="ends_at" name="ends_at" type="date" value="{{ old('ends_at', $discount['ends_date']) }}">
                <p class="hint">Leave empty to remove the end date.</p>
                @error('ends_at') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="max_redemptions">Maximum uses (optional)</label>
                <input class="input" id="max_redemptions" name="max_redemptions" type="number" min="1" value="{{ old('max_redemptions', $discount['max']) }}" placeholder="Unlimited">
                <p class="hint">Used so far: {{ $discount['redemptions'] }}.</p>
                @error('max_redemptions') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="max_redemptions_per_customer">Maximum uses per customer (optional)</label>
                <input class="input" id="max_redemptions_per_customer" name="max_redemptions_per_customer" type="number" min="1" value="{{ old('max_redemptions_per_customer', $discount['max_per_customer']) }}" placeholder="Unlimited">
                @error('max_redemptions_per_customer') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            @if (! empty($discount['product_names']))
                <div class="field full">
                    <label>Product limit</label>
                    <p class="hint">This code is limited in Polar to: {{ implode(', ', $discount['product_names']) }}. Customers can use it on the Polar payment page, not in the OneNetly cart.</p>
                </div>
            @endif
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save changes</button>
            <a href="{{ route('admin.discounts.index') }}" class="btn btn-outline">Back to promo codes</a>
        </div>
    </form>
</div>
@endsection
