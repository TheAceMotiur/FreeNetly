@extends('layouts.app')

@section('title', 'Web Hosting Plans')

@section('meta_description', 'Compare FreeNetly web hosting plans. Fast hosting with no hidden fees and simple monthly prices.')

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
        <p>Simple monthly prices with no setup fees. Pick the plan that fits your site. You can change plan later from your dashboard.</p>
    </div>
</section>

<section class="section">
    <div class="wrap">
        @if ($isFreeUser ?? false)
            <div class="card" style="margin-bottom: 18px; max-width: 760px;">
                <span class="cell-title">You are on the Free plan.</span>
                <p class="hint" style="margin-top: 4px;">The Free plan is ad supported. Paid plans hide ads for you and add more resources for your site. Compare the plans below and upgrade when you are ready.</p>
            </div>
        @endif

        @if ($plans->isEmpty())
            <div class="card empty">No hosting plans are published yet. Check back soon.</div>
        @else
            <div class="plans">
                @foreach ($plans as $plan)
                    @include('partials.plan-card')
                @endforeach
                @include('partials.ad', ['slot' => 'banner', 'card' => true])
            </div>
        @endif

        <div class="grid grid-3" style="margin-top: 46px;">
            <div class="card">
                <span class="feature-num">NO SETUP FEE</span>
                <h3 style="margin-top: 14px; font-size: 19px;">Free migration</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">We move your existing site to FreeNetly at no cost.</p>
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

@if ($plans->isNotEmpty())
    @php
        $compareRows = [
            'Websites' => '/website/i',
            'Storage' => '/storage|disk/i',
            'Email accounts' => '/email/i',
            'Backups' => '/backup/i',
            'Free SSL' => '/\bssl\b/i',
            'Global CDN' => '/\bcdn\b/i',
            'Free domain' => '/free domain/i',
            'Support' => '/support/i',
        ];
        $planCells = [];
        $extraFeatures = [];
        foreach ($plans as $plan) {
            $cells = array_fill_keys(array_keys($compareRows), []);
            foreach (($plan->features ?? []) as $feature) {
                $matched = false;
                foreach ($compareRows as $label => $regex) {
                    if (preg_match($regex, $feature)) {
                        $cells[$label][] = $feature;
                        $matched = true;
                        break;
                    }
                }
                if (! $matched) {
                    $extraFeatures[$plan->id][] = $feature;
                }
            }
            $planCells[$plan->id] = $cells;
        }
        $hasExtra = ! empty($extraFeatures);
    @endphp

    <section class="section-tight" style="padding-top: 0;">
        <div class="wrap">
            <div class="section-head" style="margin-bottom: 22px;">
                <h2 style="font-size: 26px; margin-top: 0;">Compare plans.</h2>
            </div>

            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Feature</th>
                            @foreach ($plans as $plan)
                                <th>{{ $plan->name }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td class="cell-title">Price per month</td>
                            @foreach ($plans as $plan)
                                <td class="num"><b>${{ rtrim(rtrim(number_format((float) $plan->price, 2, '.', ''), '0'), '.') }}</b></td>
                            @endforeach
                        </tr>
                        @foreach ($compareRows as $label => $regex)
                            @php
                                $anyValue = false;
                                foreach ($plans as $plan) {
                                    if (! empty($planCells[$plan->id][$label])) {
                                        $anyValue = true;
                                        break;
                                    }
                                }
                            @endphp
                            @if ($anyValue)
                                <tr>
                                    <td class="cell-title">{{ $label }}</td>
                                    @foreach ($plans as $plan)
                                        <td>
                                            @forelse ($planCells[$plan->id][$label] as $line)
                                                <div>{{ $line }}</div>
                                            @empty
                                                <span class="muted">—</span>
                                            @endforelse
                                        </td>
                                    @endforeach
                                </tr>
                            @endif
                        @endforeach
                        @if ($hasExtra)
                            <tr>
                                <td class="cell-title">Also included</td>
                                @foreach ($plans as $plan)
                                    <td>
                                        @forelse (($extraFeatures[$plan->id] ?? []) as $line)
                                            <div>{{ $line }}</div>
                                        @empty
                                            <span class="muted">—</span>
                                        @endforelse
                                    </td>
                                @endforeach
                            </tr>
                        @endif
                        <tr>
                            <td class="cell-title">Choose</td>
                            @foreach ($plans as $plan)
                                <td><a href="#plan-{{ $plan->id }}" class="link-arrow">Add {{ $plan->name }} →</a></td>
                            @endforeach
                        </tr>
                    </tbody>
                </table>
            </div>
            <p class="hint" style="margin-top: 12px;">Prices are in US dollars. Taxes are added at checkout when they apply. The table scrolls sideways on a small screen.</p>
        </div>
    </section>
@endif

@include('partials.ad', ['slot' => 'banner'])

<section class="section-tight">
    <div class="wrap">
        <div class="grid grid-3">
            <div class="card">
                <span class="feature-num">CHANGE PLANS</span>
                <h3 style="margin-top: 14px; font-size: 19px;">Upgrade or downgrade</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">Open your dashboard and click <b>Change plan</b> on an active hosting service. To upgrade, pay the price difference for the rest of this month. The new plan starts when the invoice is paid. To downgrade, the plan switches at the next renewal. There is no charge today.</p>
            </div>
            <div class="card">
                <span class="feature-num">HOW ORDERING WORKS</span>
                <h3 style="margin-top: 14px; font-size: 19px;">From cart to live site</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">Add a plan with your domain to the cart, then check out. Paid orders get an invoice you pay by card. When the invoice is paid, we create your hosting account with the plan package. The Free plan costs $0, so it is active at checkout.</p>
            </div>
            <div class="card">
                <span class="feature-num">FREE PLAN</span>
                <h3 style="margin-top: 14px; font-size: 19px;">Good for small projects</h3>
                <p class="muted" style="margin-top: 10px; font-size: 14.5px;">The Free plan has no monthly fee, no renewal and no renewal invoice. You can upgrade to a paid plan later. Compare the features above to see what each plan includes.</p>
            </div>
        </div>
    </div>
</section>

@include('partials.ad', ['slot' => 'banner'])
@endsection
