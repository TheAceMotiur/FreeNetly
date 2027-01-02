@extends('layouts.app')

@section('title', 'Showcase — sites on free subdomains')

@section('meta_description', 'Browse websites made on FreeNetly free subdomains. See real sites from our community and get your own free subdomain.')

@section('canonical', route('showcase.index'))

@push('jsonld')
    @php
        $crumbSchema = \App\Support\Seo::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'Showcase', 'url' => route('showcase.index')],
        ]);
    @endphp
    <script type="application/ld+json">{!! \App\Support\Seo::json([$crumbSchema]) !!}</script>
@endpush

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Showcase</span>
        <h1>Sites built on FreeNetly.</h1>
        <p>Real sites from our community, all on free subdomains. Open one for ideas, then start your own site today.</p>
        <div class="form-actions" style="margin-top: 18px;">
            <a href="{{ route('hosting.index') }}" class="btn btn-light btn-sm">Get a free subdomain</a>
            <a href="{{ route('subdomains.rules') }}" class="btn btn-outline btn-sm">Subdomain rules</a>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @include('partials.ad', ['slot' => 'banner'])

        @if ($sites->isEmpty())
            <div class="card empty">
                No sites are listed yet. Customers can add their site from the dashboard with the "List on showcase" button.
                <a href="{{ route('hosting.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Get your own free subdomain</a>
                and be the first.
            </div>
        @else
            <div class="grid" style="grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 16px;">
                @foreach ($sites as $site)
                    <div class="card" style="display: flex; flex-direction: column; gap: 10px;">
                        <span class="badge badge-active" style="align-self: flex-start;">Free subdomain</span>
                        <div class="cell-title mono" style="font-size: 15px;">{{ $site->domain }}</div>
                        <div class="form-actions" style="margin-top: auto;">
                            <a href="https://{{ $site->domain }}" class="btn btn-light btn-sm" target="_blank" rel="nofollow noopener">Visit site</a>
                            <a href="{{ route('subdomains.report', ['domain' => $site->domain]) }}" class="btn btn-outline btn-sm">Report</a>
                        </div>
                    </div>
                @endforeach
            </div>

            <p class="hint" style="margin-top: 16px;">
                Sites are listed by their owners. We check every report and remove sites that break the
                <a href="{{ route('subdomains.rules') }}" style="text-decoration: underline;">free subdomain rules</a>.
            </p>
        @endif

        @include('partials.ad', ['slot' => 'multiplex', 'format' => 'multiplex'])
    </div>
</section>
@endsection
