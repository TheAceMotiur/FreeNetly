@extends('layouts.app')

@section('title', $error === null && $promo ? 'Offer '.$code : 'Offer')

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Offer</span>
        @if ($error !== null || ! $promo)
            <h1>This offer is not available.</h1>
            <p>{{ $error ?? 'This offer code was not found.' }}</p>
            <div class="form-actions" style="margin-top: 18px;">
                <a href="{{ route('hosting.index') }}" class="btn btn-light btn-sm">See hosting plans</a>
                <a href="{{ route('cart.index') }}" class="btn btn-outline btn-sm">Open cart</a>
            </div>
        @else
            <h1>Save {{ $promo->label() }} with code {{ $promo->code }}.</h1>
            <p>
                @if ($promo->restricted && $promo->productNames !== [])
                    This code works on these hosting plans: {{ implode(', ', $promo->productNames) }}.
                @elseif ($promo->restricted)
                    This code works on selected hosting plans only. Add a matching plan to your cart.
                @else
                    This code works on hosting plans and domain names in your cart.
                @endif
                @if ($promo->minTotal !== null)
                    Minimum order: ${{ number_format($promo->minTotal, 2) }}.
                @endif
                @if ($promo->expiresAt)
                    Ends {{ $promo->expiresAt->format('M j, Y') }}.
                @endif
            </p>
            <div class="form-actions" style="margin-top: 18px;">
                <a href="{{ route('cart.index', ['promo' => $promo->code]) }}" class="btn btn-light btn-sm">Apply code in my cart</a>
                <a href="{{ route('hosting.index') }}" class="btn btn-outline btn-sm">All hosting plans</a>
            </div>
        @endif
    </div>
</section>

@if ($error === null && $promo && $plans->isNotEmpty())
    <section class="section-tight">
        <div class="wrap">
            <div class="section-head" style="margin-bottom: 18px;">
                <h2 style="font-size: 24px; margin: 0;">Eligible hosting plans</h2>
            </div>
            <div class="plans">
                @foreach ($plans as $plan)
                    @include('partials.plan-card', ['plan' => $plan])
                @endforeach
            </div>
            <p class="hint" style="margin-top: 14px;">Add a plan to your cart, then open <a href="{{ route('cart.index', ['promo' => $promo->code]) }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">your cart with the code</a> to apply it. The code is checked again at checkout.</p>
        </div>
    </section>
@endif
@endsection
