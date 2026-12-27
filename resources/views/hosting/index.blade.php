@extends('layouts.app')

@section('title', 'Web Hosting Plans')

@section('meta_description', 'Compare OneNetly web hosting plans. Fast hosting with no hidden fees and simple monthly prices.')
@section('canonical', route('hosting.index'))

@push('jsonld')
    @php
        $productSchemas = [];
        foreach ($plans as $plan) {
            $productSchemas[] = \App\Support\Seo::product($plan);
        }
    @endphp
    <script type="application/ld+json">{!! \App\Support\Seo::json($productSchemas) !!}</script>
@endpush

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Web hosting</span>
        <h1>Pick a plan. Start building.</h1>
        <p>Simple monthly prices with no setup fees. Every plan includes free SSL, daily backups and 24/7 support.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        @if ($plans->isEmpty())
            <div class="card empty">No hosting plans are published yet. Check back soon.</div>
        @else
            <div class="plans">
                @foreach ($plans as $plan)
                    @include('partials.plan-card')
                @endforeach
            </div>
        @endif

        <div class="grid grid-3" style="margin-top: 46px;">
            <div class="card">
                <span class="feature-num">NO SETUP FEE</span>
                <h3 style="margin-top: 14px; font-size: 19px;">Free migration</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">We move your existing site to OneNetly at no cost.</p>
            </div>
            <div class="card">
                <span class="feature-num">NO LOCK-IN</span>
                <h3 style="margin-top: 14px; font-size: 19px;">Monthly billing</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">Cancel any time. No long contract to sign.</p>
            </div>
            <div class="card">
                <span class="feature-num">NO RISK</span>
                <h3 style="margin-top: 14px; font-size: 19px;">30-day money back</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">Not happy in the first month? Get a full refund.</p>
            </div>
        </div>
    </div>
</section>
@endsection
