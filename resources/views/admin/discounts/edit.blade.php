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
            @php
                $planProductIds = $plans->pluck('polar_product_id')->all();
                $otherIds = array_values(array_diff($discount['product_ids'], $planProductIds));
                $otherNames = [];
                $selectedProducts = (array) old('products', $discount['product_ids']);

                foreach ($discount['product_ids'] as $i => $productId) {
                    if (in_array($productId, $otherIds, true)) {
                        $otherNames[] = $discount['product_names'][$i] ?? $productId;
                    }
                }
            @endphp
            <div class="field full">
                <label>Limit to hosting plans (optional)</label>
                <p class="hint">Leave all unchecked to let the code work on every item. A checked plan needs a Polar product ID, set in Admin → Hosting plans.</p>
                @if ($plans->isNotEmpty())
                    <div style="display: flex; flex-wrap: wrap; gap: 14px; margin-top: 10px;">
                        @foreach ($plans as $plan)
                            <label class="check">
                                <input type="checkbox" name="products[]" value="{{ $plan->polar_product_id }}" @checked(in_array($plan->polar_product_id, $selectedProducts, true))>
                                {{ $plan->name }}
                            </label>
                        @endforeach
                    </div>
                @else
                    <p class="hint" style="margin-top: 8px;">No hosting plan has a Polar product ID yet.</p>
                @endif
                @error('products') <p class="error-text">{{ $message }}</p> @enderror
                @if (! empty($otherIds))
                    <p class="hint" style="margin-top: 10px;">This code is also limited in Polar to: {{ implode(', ', $otherNames) }}. These products are not linked to a hosting plan here, so they are kept when you save. Remove them in the Polar dashboard.</p>
                    @foreach ($otherIds as $otherId)
                        <input type="hidden" name="products[]" value="{{ $otherId }}">
                    @endforeach
                @endif
            </div>
        </div>

        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save changes</button>
            <a href="{{ route('admin.discounts.index') }}" class="btn btn-outline">Back to promo codes</a>
        </div>
    </form>
</div>
@endsection
