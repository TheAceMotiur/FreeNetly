@extends('layouts.app')

@section('title', 'Free vs paid web hosting')

@section('meta_description', 'Compare the FreeNetly Free plan with paid web hosting. See what each one includes, where ads show, and which plan fits your site.')

@section('canonical', route('compare'))

@push('jsonld')
    @php
        $faqs = [
            ['q' => 'Is the FreeNetly Free plan really free?', 'a' => 'Yes. The Free plan costs $0 and has no renewal invoice. You can use a free subdomain and upgrade to a paid plan at any time.'],
            ['q' => 'Why do I see ads on FreeNetly?', 'a' => 'FreeNetly shows ads on some public pages to keep the Free plan free. Ads never show on account, cart, checkout or admin pages. Customers with an active paid hosting plan do not see ads when signed in.'],
            ['q' => 'Do paid plans remove ads?', 'a' => 'Yes. When you are signed in with an active paid hosting plan, FreeNetly pages show no ads for you.'],
            ['q' => 'Can I move from the Free plan to a paid plan later?', 'a' => 'Yes. Open your dashboard and click Upgrade plan on your free hosting service. The new plan starts when the upgrade invoice is paid.'],
        ];
        $crumbSchema = \App\Support\Seo::breadcrumbs([
            ['name' => 'Home', 'url' => route('home')],
            ['name' => 'Free vs paid hosting', 'url' => route('compare')],
        ]);
    @endphp
    <script type="application/ld+json">{!! \App\Support\Seo::json([\App\Support\Seo::faq($faqs), $crumbSchema]) !!}</script>
@endpush

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Compare</span>
        <h1>Free vs paid hosting.</h1>
        <p>Start on the Free plan with a free subdomain. Move to a paid plan when your site grows. Both run on the same fast hosting, so you never need to start over.</p>
        <div class="form-actions" style="margin-top: 18px;">
            <a href="{{ route('hosting.index') }}" class="btn btn-light btn-sm">See hosting plans</a>
            <a href="{{ route('domains.index') }}" class="btn btn-outline btn-sm">Find a domain</a>
        </div>
    </div>
</section>

<section class="section-tight">
    <div class="wrap" style="max-width: 960px;">
        @include('partials.ad', ['slot' => 'banner'])

        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>What you get</th>
                        <th>FreeNetly Free</th>
                        <th>FreeNetly paid plan</th>
                        <th>Typical paid host</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="cell-title">Monthly cost</td>
                        <td><b>$0</b></td>
                        <td>From the price list</td>
                        <td>Varies by host and plan</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Renewal invoice</td>
                        <td>No renewal</td>
                        <td>Monthly, cancel any time</td>
                        <td>Often yearly and renews at a higher price</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Free subdomain</td>
                        <td>Yes</td>
                        <td>Yes, and more allowed</td>
                        <td>Usually not included</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Free SSL</td>
                        <td>Yes</td>
                        <td>Yes</td>
                        <td>Often a paid add-on</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Daily backups</td>
                        <td>Yes</td>
                        <td>Yes</td>
                        <td>Often only on higher plans</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Control panel and auto login</td>
                        <td>Yes</td>
                        <td>Yes</td>
                        <td>Varies</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Support tickets</td>
                        <td>Yes</td>
                        <td>Yes</td>
                        <td>Varies</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Ads on FreeNetly pages</td>
                        <td>Yes</td>
                        <td>No, when signed in</td>
                        <td>—</td>
                    </tr>
                    <tr>
                        <td class="cell-title">Upgrade later without moving your site</td>
                        <td>Yes</td>
                        <td>Yes</td>
                        <td>—</td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top: 12px;">Paid host details come from common market plans. Check the exact terms on each host before you buy. FreeNetly plan details and prices are on the <a href="{{ route('hosting.index') }}" style="text-decoration: underline;">hosting page</a>.</p>
    </div>
</section>

<section class="section-tight" style="padding-top: 0;">
    <div class="wrap" style="max-width: 960px;">
        <div class="grid grid-2">
            <div class="card">
                <span class="eyebrow">Free plan</span>
                <h2 style="font-size: 22px; margin-top: 10px;">Good for tests, portfolios and small pages</h2>
                <ul class="plan-features" style="margin-top: 12px;">
                    <li>Pick a free subdomain like <span class="mono">mysite.netly.im</span>.</li>
                    <li>No monthly fee and no renewal invoice.</li>
                    <li>Free SSL, daily backups and the control panel.</li>
                    <li>Upgrade to a paid plan later without moving your site.</li>
                    <li>FreeNetly pages show ads for Free plan users.</li>
                </ul>
                <div class="form-actions" style="margin-top: 16px;">
                    <a href="{{ route('hosting.index') }}" class="btn btn-light btn-sm">Start on the Free plan</a>
                </div>
            </div>
            <div class="card">
                <span class="eyebrow">Paid plans</span>
                <h2 style="font-size: 22px; margin-top: 10px;">Good for real projects and growing sites</h2>
                <ul class="plan-features" style="margin-top: 12px;">
                    <li>More space and features for busy sites.</li>
                    <li>Use your own domain name or a free subdomain.</li>
                    <li>No ads on FreeNetly pages while you are signed in.</li>
                    <li>More free subdomains per account.</li>
                    <li>Monthly billing. Cancel any time.</li>
                </ul>
                <div class="form-actions" style="margin-top: 16px;">
                    <a href="{{ route('hosting.index') }}" class="btn btn-dark btn-sm">Compare paid plans</a>
                </div>
            </div>
        </div>
    </div>
</section>

<section class="section-tight" style="padding-top: 0;">
    <div class="wrap" style="max-width: 820px;">
        <div class="section-head" style="margin-bottom: 18px;">
            <span class="eyebrow">Questions</span>
            <h2 style="font-size: 26px; margin-top: 8px;">Free vs paid: quick answers</h2>
        </div>

        @foreach ($faqs as $faq)
            <div class="card" style="margin-bottom: 14px;">
                <h3 style="font-size: 18px;">{{ $faq['q'] }}</h3>
                <p class="muted" style="margin-top: 8px; line-height: 1.7;">{{ $faq['a'] }}</p>
            </div>
        @endforeach

        @include('partials.ad', ['slot' => 'multiplex', 'format' => 'multiplex'])
    </div>
</section>
@endsection
