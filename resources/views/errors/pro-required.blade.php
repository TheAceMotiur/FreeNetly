@extends(($adminPanel ?? false) ? 'layouts.whm' : 'layouts.app')

@section('title', 'Pro plan required')

@section('content')
    @php
        $featureTitle = $title ?? 'This feature needs the Pro plan';
        $featureMessage = $message ?? 'Upgrade to the Pro plan to use this feature.';
        $pricingUrl = rtrim(app(\App\Services\BillingLicense::class)->billingUrl(), '/').'/pricing';
        $homeUrl = ($adminPanel ?? false)
            ? \App\Services\PanelPorts::adminBase(request()).'/admin'
            : route('dashboard');
        $licenseUrl = ($adminPanel ?? false)
            ? \App\Services\PanelPorts::adminBase(request()).'/license'
            : route('license.show');
    @endphp

    <div class="panel" style="max-width:620px;margin:28px auto 0;padding:30px 24px;text-align:center">
        <span class="badge warn">Pro plan</span>
        <h2 style="font-size:20px;margin:14px 0 8px">{{ $featureTitle }}</h2>
        <p class="muted" style="font-size:14px;margin:0 0 8px">{{ $featureMessage }}</p>
        <p class="muted" style="font-size:13px;margin:0 0 20px">
            The Free plan is for your own server. API access and the reseller system need the Pro plan:
            $20 per month, or $216 per year (10% off).
        </p>
        <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
            <a class="btn" href="{{ $pricingUrl }}" target="_blank" rel="noopener">Upgrade to Pro</a>
            <a class="btn ghost" href="{{ $homeUrl }}">Back to the panel</a>
            <a class="btn ghost" href="{{ $licenseUrl }}">View license</a>
        </div>
    </div>
@endsection
