@extends('layouts.app')

@section('title', $article->title.' — Help center')

@section('meta_description')
    {{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', $article->body), 155) }}
@endsection

@section('og_type', 'article')
@section('canonical', route('kb.show', $article))

@push('jsonld')
    @php
        $articleSchema = \App\Support\Seo::article($article);
        $crumbSchema = \App\Support\Seo::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'Help center', 'url' => route('kb.index')],
            ['name' => $article->title, 'url' => route('kb.show', $article)],
        ]);
    @endphp
    <script type="application/ld+json">{!! \App\Support\Seo::json([$articleSchema, $crumbSchema]) !!}</script>
@endpush

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">{{ $article->category }} · Help center</span>
        <h1>{{ $article->title }}</h1>
        <div class="form-actions" style="margin-top: 18px;">
            <a href="{{ route('kb.index') }}" class="btn btn-outline btn-sm">Back to help center</a>
            <a href="{{ route('contact.show') }}" class="btn btn-outline btn-sm">Contact us</a>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="card" style="max-width: 820px;">
            <p style="white-space: pre-line; line-height: 1.7;">{{ $article->body }}</p>
            <p class="hint" style="margin-top: 22px;">Last updated {{ $article->updated_at->format('M j, Y') }}</p>
        </div>

        <div style="max-width: 820px;">
            @include('partials.ad', ['slot' => 'in_article', 'format' => 'in_article'])
        </div>

        <div class="card" style="max-width: 820px; margin-top: 16px;">
            <div class="cell-title">Was this article helpful?</div>
            @if ($totalVotes > 0)
                <p class="hint" style="margin-top: 6px;">{{ $helpful }} of {{ $totalVotes }} reader{{ $totalVotes === 1 ? '' : 's' }} found this helpful.</p>
            @endif
            @if ($hasVoted)
                <p class="hint" style="margin-top: 8px;">Thank you for your feedback.</p>
            @else
                <div class="actions" style="margin-top: 12px;">
                    <form method="POST" action="{{ route('kb.feedback', $article) }}">
                        @csrf
                        <input type="hidden" name="helpful" value="1">
                        <button type="submit" class="btn btn-light btn-sm">Yes</button>
                    </form>
                    <form method="POST" action="{{ route('kb.feedback', $article) }}">
                        @csrf
                        <input type="hidden" name="helpful" value="0">
                        <button type="submit" class="btn btn-outline btn-sm">No</button>
                    </form>
                </div>
            @endif
        </div>

        @if ($related->isNotEmpty())
            <div style="max-width: 820px; margin-top: 28px;">
                <h2 style="font-size: 20px; margin: 0 0 12px;">More in {{ $article->category }}</h2>
                <div class="actions" style="flex-direction: column; align-items: flex-start; gap: 8px;">
                    @foreach ($related as $item)
                        <a href="{{ route('kb.show', $item) }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">{{ $item->title }}</a>
                    @endforeach
                </div>
            </div>
        @endif

        <div style="max-width: 820px;">
            @include('partials.ad', ['slot' => 'multiplex', 'format' => 'multiplex'])
        </div>
    </div>
</section>
@endsection
