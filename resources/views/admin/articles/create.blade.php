@extends('layouts.admin')

@section('title', 'New help article')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Help center</span>
        <h1>New article.</h1>
        <p>Write an answer for customers. You can hide it until it is ready.</p>
    </div>
    <a href="{{ route('admin.articles.index') }}" class="btn btn-outline btn-sm">Back to articles</a>
</div>

<form method="POST" action="{{ route('admin.articles.store') }}" class="card" style="max-width: 860px;">
    @csrf
    @include('admin.articles._form')

    <div class="form-actions" style="margin-top: 20px;">
        <button type="submit" class="btn btn-light">Create article</button>
        <a href="{{ route('admin.articles.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
@endsection
