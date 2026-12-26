@extends('layouts.admin')

@section('title', 'New hosting plan')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Hosting plans</span>
        <h1>New plan.</h1>
        <p>Add a hosting plan to the website.</p>
    </div>
    <a href="{{ route('admin.plans.index') }}" class="link-arrow">← Back to plans</a>
</div>

@include('admin.plans._form')
@endsection
