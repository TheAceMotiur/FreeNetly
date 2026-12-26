@extends('layouts.admin')

@section('title', 'Edit announcement')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Announcements</span>
        <h1>Edit announcement.</h1>
        <p>{{ $announcement->title }}</p>
    </div>
    <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline btn-sm">Back to announcements</a>
</div>

<form method="POST" action="{{ route('admin.announcements.update', $announcement) }}" class="card" style="max-width: 820px;">
    @csrf
    @method('PUT')
    @include('admin.announcements._form')

    <div class="form-actions" style="margin-top: 20px;">
        <button type="submit" class="btn btn-light">Save announcement</button>
        <a href="{{ route('admin.announcements.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
@endsection
