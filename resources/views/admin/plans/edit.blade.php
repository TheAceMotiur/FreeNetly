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
@endsection
