@extends('layouts.admin')

@section('title', 'Help articles')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Help articles.</h1>
        <p>Articles shown in the public help center at /help.</p>
    </div>
    <a href="{{ route('admin.articles.create') }}" class="btn btn-light btn-sm">+ New article</a>
</div>

@if ($articles->isEmpty())
    <div class="card empty">No help articles yet. Create the first one.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Title</th>
                    <th>Category</th>
                    <th>Order</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($articles as $article)
                    <tr>
                        <td>
                            <div class="cell-title">{{ $article->title }}</div>
                            <div class="cell-sub mono">/help/{{ $article->slug }}</div>
                        </td>
                        <td><span class="badge">{{ $article->category }}</span></td>
                        <td class="num muted">{{ $article->sort_order }}</td>
                        <td>
                            <span class="badge badge-{{ $article->is_published ? 'active' : 'cancelled' }}">{{ $article->is_published ? 'Published' : 'Hidden' }}</span>
                        </td>
                        <td class="num muted">{{ $article->updated_at->format('M j, Y') }}</td>
                        <td>
                            <div class="actions">
                                @if ($article->is_published)
                                    <a href="{{ route('kb.show', $article) }}" class="btn btn-outline btn-sm">View</a>
                                @endif
                                <a href="{{ route('admin.articles.edit', $article) }}" class="btn btn-outline btn-sm">Edit</a>
                                <form method="POST" action="{{ route('admin.articles.destroy', $article) }}" onsubmit="return confirm('Delete article {{ $article->title }}?');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
@endsection
