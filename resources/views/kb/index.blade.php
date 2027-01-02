@extends('layouts.app')

@section('title', 'Help center')

@section('meta_description', 'Help articles for FreeNetly web hosting, domains, billing and your account.')
@section('canonical', route('kb.index'))

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Help center</span>
        <h1>How can we help?</h1>
        <p>Read the answers to common questions about hosting, domains, billing and your account.</p>

        <form method="GET" action="{{ route('kb.index') }}" class="actions" style="margin-top: 20px; max-width: 460px;">
            <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Search help articles" aria-label="Search help articles" style="flex: 1; min-width: 0;">
            <button type="submit" class="btn btn-light btn-sm">Search</button>
        </form>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($articles->isEmpty())
            <div class="card empty">
                @if ($q !== '')
                    No help articles match "{{ $q }}".
                @else
                    No help articles yet.
                @endif
                <a href="{{ route('contact.show') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Send us a message</a>
                and our team will help.
            </div>
        @else
            @if ($q !== '')
                <p class="muted" style="margin-bottom: 18px; font-size: 14px;">
                    {{ $articles->count() }} {{ \Illuminate\Support\Str::plural('article', $articles->count()) }} match "{{ $q }}".
                    <a href="{{ route('kb.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Clear search</a>
                </p>
            @endif
            @foreach ($grouped as $category => $items)
                <div style="margin-bottom: 30px;">
                    <h2 style="font-size: 22px; margin: 0 0 14px;">{{ $category }}</h2>
                    <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 16px;">
                        @foreach ($items as $article)
                            <a href="{{ route('kb.show', $article) }}" class="card" style="display: block; text-decoration: none;">
                                <div class="cell-title">{{ $article->title }}</div>
                                <p class="muted" style="font-size: 14px; margin-top: 8px;">{{ e(\Illuminate\Support\Str::limit($article->body, 130)) }}</p>
                            </a>
                            @if ($loop->index === 1 && $loop->parent->first)
                                @include('partials.ad', ['slot' => 'banner', 'card' => true])
                            @endif
                        @endforeach
                    </div>
                </div>
            @endforeach
        @endif

        @include('partials.ad', ['slot' => 'banner'])

        <div class="card" style="margin-top: 10px;">
            <div class="cell-title">Still need help?</div>
            <p class="muted" style="font-size: 14px; margin-top: 8px;">Send us a message and our team will answer you.</p>
            <div class="form-actions" style="margin-top: 14px;">
                <a href="{{ route('contact.show') }}" class="btn btn-light btn-sm">Contact us</a>
                @auth
                    <a href="{{ route('tickets.create') }}" class="btn btn-outline btn-sm">Open a support ticket</a>
                @endauth
            </div>
        </div>
    </div>
</section>
@endsection
