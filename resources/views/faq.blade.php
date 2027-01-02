@extends('layouts.app')

@section('title', 'Frequently asked questions')

@section('meta_description', 'Answers about FreeNetly web hosting, domain names, payments, refunds, renewals and support.')

@section('canonical', route('faq.index'))

@push('jsonld')
    @php
        $faqSchema = \App\Support\Seo::faq($faqs);
        $crumbSchema = \App\Support\Seo::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'FAQ', 'url' => route('faq.index')],
        ]);
    @endphp
    <script type="application/ld+json">{!! \App\Support\Seo::json([$faqSchema, $crumbSchema]) !!}</script>
@endpush

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">FAQ</span>
        <h1>Frequently asked questions.</h1>
        <p>Short answers about hosting, domains, payments and your account. Still need help? Open a support ticket from your dashboard.</p>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div style="max-width: 820px;">
            @foreach ($faqs as $index => $faq)
                <div class="card" style="margin-bottom: 14px;">
                    <h2 style="font-size: 19px;">{{ $faq['q'] }}</h2>
                    <p class="muted" style="margin-top: 10px; line-height: 1.7;">{{ $faq['a'] }}</p>
                </div>
            @endforeach

            @include('partials.ad', ['slot' => 'multiplex', 'format' => 'multiplex'])

            <div class="card">
                <span class="eyebrow">More help</span>
                <div class="form-actions" style="margin-top: 12px;">
                    <a href="{{ route('kb.index') }}" class="btn btn-light btn-sm">Help center</a>
                    <a href="{{ route('contact.show') }}" class="btn btn-outline btn-sm">Contact us</a>
                    <a href="{{ route('status.index') }}" class="btn btn-outline btn-sm">System status</a>
                </div>
            </div>
        </div>
    </div>
</section>
@endsection
