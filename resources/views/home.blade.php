@extends('layouts.app')

@section('content')
@if ($announcements->isNotEmpty())
<section class="wrap" style="padding-top: 26px;">
    @foreach ($announcements as $announcement)
        <div class="card" style="margin-bottom: 12px;">
            <span class="eyebrow">Announcement</span>
            <div class="cell-title" style="margin-top: 8px;">{{ $announcement->title }}</div>
            <p class="muted" style="font-size: 14px; margin-top: 6px; white-space: pre-line;">{{ $announcement->body }}</p>
        </div>
    @endforeach
</section>
@endif

<section class="hero">
    <div class="wrap">
        <span class="eyebrow">FreeNetly — hosting + domains</span>
        <h1>The internet,<br><span class="muted">without the friction.</span></h1>
        <p class="lead">Fast web hosting and domain names in one place. Simple prices, free SSL, and a control panel that stays out of your way.</p>

        <div class="hero-search">
            <form method="GET" action="{{ route('domains.index') }}" class="search-bar" role="search">
                <svg class="search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
                <input type="text" name="q" value="{{ old('q') }}" placeholder="Find your domain — e.g. youridea" autocomplete="off" aria-label="Domain name">
                <button type="submit" class="btn btn-light">Search domains</button>
            </form>

            <div class="tld-chips">
                @foreach ($tlds as $tld => $info)
                    <a class="chip" href="#"><b>.{{ $tld }}</b> ${{ number_format($info['price'], 2) }}</a>
                @endforeach
            </div>
        </div>

        <div class="hero-foot">
            <span>99.99% uptime target</span>
            <span>Free SSL</span>
            <span>30-day money back</span>
        </div>
    </div>
</section>

<section class="wrap">
    <div class="stats">
        <div class="stat"><b>99.99%</b><span>Uptime target</span></div>
        <div class="stat"><b>Free</b><span>SSL certificates</span></div>
        <div class="stat"><b>24/7</b><span>Support</span></div>
        <div class="stat"><b>30 days</b><span>Money back</span></div>
    </div>
</section>

@include('partials.ad', ['slot' => 'banner'])

<section class="section" id="hosting">
    <div class="wrap">
        <div class="section-head">
            <span class="eyebrow">Web hosting</span>
            <h2>Plans that scale with you.</h2>
            <p>Start small. Upgrade when your traffic grows. Every plan includes a free domain for the first year.</p>
        </div>

        @if ($plans->isEmpty())
            <div class="card empty">No hosting plans are published yet. Check back soon.</div>
        @else
            <div class="plans">
                @foreach ($plans as $plan)
                    @include('partials.plan-card')
                @endforeach
            </div>
        @endif

        <p style="margin-top: 26px;">
            <a href="{{ route('hosting.index') }}" class="link-arrow">Compare all plans →</a>
        </p>
    </div>
</section>

<section class="section" id="features">
    <div class="wrap">
        <div class="section-head">
            <span class="eyebrow">Included</span>
            <h2>Everything you need to go live.</h2>
            <p>No add-on wall. These features come with every FreeNetly hosting plan.</p>
        </div>

        <div class="grid grid-3">
            <div class="card card-hover feature">
                <span class="feature-num">01</span>
                <h3>NVMe storage</h3>
                <p>Load pages in milliseconds with fast solid-state storage on every plan.</p>
            </div>
            <div class="card card-hover feature">
                <span class="feature-num">02</span>
                <h3>Free SSL</h3>
                <p>Secure your site with an automatic HTTPS certificate. It renews itself.</p>
            </div>
            <div class="card card-hover feature">
                <span class="feature-num">03</span>
                <h3>Daily backups</h3>
                <p>We save a copy of your site every day. Restore it with one click.</p>
            </div>
            <div class="card card-hover feature">
                <span class="feature-num">04</span>
                <h3>Global CDN</h3>
                <p>Your files are served from edge locations near your visitors.</p>
            </div>
            <div class="card card-hover feature">
                <span class="feature-num">05</span>
                <h3>Developer tools</h3>
                <p>PHP, MySQL, Node.js, Git deploys and SSH. Use the stack you already know.</p>
            </div>
            <div class="card card-hover feature">
                <span class="feature-num">06</span>
                <h3>24/7 support</h3>
                <p>Real people, around the clock. Most tickets get an answer in under 15 minutes.</p>
            </div>
        </div>
    </div>
</section>

@include('partials.ad', ['slot' => 'banner'])

<section class="section" id="pricing">
    <div class="wrap">
        <div class="section-head">
            <span class="eyebrow">Domain names</span>
            <h2>Simple domain pricing.</h2>
            <p>Year one prices. Free WHOIS privacy and DNS management on every domain.</p>
        </div>

        <div class="tld-grid">
            @foreach ($tlds as $tld => $info)
                <a class="tld-cell" href="{{ route('domains.index') }}">
                    <span>
                        <span class="tld">.{{ $tld }}</span>
                        <span class="tld-label">{{ $info['label'] }}</span>
                    </span>
                    <span class="tld-price">${{ number_format($info['price'], 2) }}/yr</span>
                </a>
            @endforeach
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        <div class="cta-band">
            <h2>Ready to put your idea online?</h2>
            <p>Pick a plan, choose a domain, and publish in minutes. Cancel any time.</p>
            <div class="cta-actions">
                <a href="{{ route('hosting.index') }}" class="btn btn-dark">See hosting plans</a>
                <a href="{{ route('domains.index') }}" class="btn btn-outline">Find a domain</a>
            </div>
        </div>
    </div>
</section>
@endsection
