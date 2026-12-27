@extends('layouts.admin')

@section('title', 'Edit hosting plan')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Hosting plans</span>
        <h1>Edit {{ $plan->name }}.</h1>
        <p>Change the price, features or visibility of this plan.</p>
    </div>
    <a href="{{ route('admin.plans.index') }}" class="link-arrow">← Back to plans</a>
</div>

@include('admin.plans._form')

@if (($polarConfigured ?? false) && filled($plan->polar_product_id))
    <div class="admin-card" style="margin-top: 18px;">
        <span class="eyebrow">Polar product</span>
        @if (is_array($polarMismatch ?? null) && $polarMismatch['in_sync'])
            <p class="hint" style="margin-top: 8px;">The Polar product matches this plan: {{ $polarMismatch['name'] }} at ${{ number_format((float) $polarMismatch['price'], 2) }}/mo.</p>
        @elseif (is_array($polarMismatch ?? null) && $polarMismatch['linked'])
            <p class="hint" style="margin-top: 8px;">
                The Polar product is out of step with this plan.
                Polar has: {{ $polarMismatch['name'] }} at {{ $polarMismatch['price'] !== null ? '$'.number_format((float) $polarMismatch['price'], 2).'/mo' : 'an unknown price' }}.
                This plan: {{ $plan->name }} at ${{ number_format((float) $plan->price, 2) }}/mo.
                Save plan changes first, then update Polar below.
            </p>
            <form method="POST" action="{{ route('admin.plans.polar-sync', $plan) }}" style="margin-top: 14px;" onsubmit="return confirm('Update the Polar product to {{ $plan->name }} at ${{ number_format((float) $plan->price, 2) }}/mo?');">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">Update Polar product to match this plan</button>
            </form>
        @else
            <p class="hint" style="margin-top: 8px;">The linked Polar product was not found in the product list. Check the product ID and the Polar environment, or pick the right product in the form above.</p>
        @endif
    </div>
@endif

@if (($polarConfigured ?? false) && blank($plan->polar_product_id))
    <form method="POST" action="{{ route('admin.plans.polar-product', $plan) }}" class="admin-card" style="margin-top: 18px;">
        @csrf
        <span class="eyebrow">Polar</span>
        <p class="hint" style="margin-top: 8px;">Create a monthly product in Polar for this plan with the same name and price, then link it. Save plan changes first if you changed the name or price.</p>
        <div class="form-actions" style="margin-top: 14px;">
            <button type="submit" class="btn btn-outline btn-sm">Create Polar product for this plan</button>
        </div>
    </form>
@endif
@endsection
