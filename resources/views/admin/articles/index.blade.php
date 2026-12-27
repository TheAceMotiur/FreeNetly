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

<div class="grid grid-2" style="align-items: start; margin-bottom: 18px;">
    <div class="card">
        <span class="eyebrow">Top help center searches</span>
        @if ($topSearches->isEmpty())
            <p class="hint" style="margin-top: 10px;">No help center searches yet.</p>
        @else
            <div class="table-wrap" style="margin-top: 12px;">
                <table class="table">
                    <thead><tr><th>Search</th><th class="num">Times</th><th class="num">Results</th></tr></thead>
                    <tbody>
                        @foreach ($topSearches as $search)
                            <tr>
                                <td class="cell-title">{{ $search->query }}</td>
                                <td class="num">{{ $search->total }}</td>
                                <td class="num muted">{{ $search->min_results === 0 ? 'none' : $search->min_results }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
    <div class="card">
        <span class="eyebrow">Searches with no results</span>
        @if ($noResultSearches->isEmpty())
            <p class="hint" style="margin-top: 10px;">No empty searches yet. When a search finds nothing, it shows here so you can add an article.</p>
        @else
            <div class="table-wrap" style="margin-top: 12px;">
                <table class="table">
                    <thead><tr><th>Search</th><th>When</th></tr></thead>
                    <tbody>
                        @foreach ($noResultSearches as $search)
                            <tr>
                                <td class="cell-title">{{ $search->query }}</td>
                                <td class="num muted">{{ $search->created_at->format('M j, Y H:i') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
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
                    <th>Helpful</th>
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
                        <td class="num muted">
                            @php($vote = $feedback[$article->id] ?? null)
                            @if ($vote)
                                {{ (int) $vote->yes_count }} / {{ (int) $vote->no_count }}
                            @else
                                —
                            @endif
                        </td>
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
