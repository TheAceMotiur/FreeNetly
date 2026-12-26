@extends('layouts.admin')

@section('title', 'Edit help article')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Help center</span>
        <h1>Edit article.</h1>
        <p>{{ $article->title }}</p>
    </div>
    <div class="actions">
        @if ($article->is_published)
            <a href="{{ route('kb.show', $article) }}" class="btn btn-outline btn-sm">View</a>
        @endif
        <a href="{{ route('admin.articles.index') }}" class="btn btn-outline btn-sm">Back to articles</a>
    </div>
</div>

<form method="POST" action="{{ route('admin.articles.update', $article) }}" class="card" style="max-width: 860px;">
    @csrf
    @method('PUT')
    @include('admin.articles._form')

    <div class="form-actions" style="margin-top: 20px;">
        <button type="submit" class="btn btn-light">Save article</button>
        <a href="{{ route('admin.articles.index') }}" class="btn btn-outline">Cancel</a>
    </div>
</form>
@endsection
