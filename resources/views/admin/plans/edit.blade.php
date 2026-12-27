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
