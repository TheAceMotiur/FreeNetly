@extends('layouts.admin')

@section('title', 'New announcement')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Announcements</span>
        <h1>New announcement.</h1>
        <p>It shows at the top of the home page and the customer dashboard while it is active.</p>
    </div>
    <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline btn-sm">Back to announcements</a>
</div>

<form method="POST" action="{{ route('admin.announcements.store') }}" class="card" style="max-width: 820px;">
    @csrf
    @include('admin.announcements._form')

    <div class="form-actions" style="margin-top: 20px;">
        <button type="submit" class="btn btn-light">Create announcement</button>
        <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
@endsection
