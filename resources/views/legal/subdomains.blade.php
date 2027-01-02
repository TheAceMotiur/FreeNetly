@extends('layouts.app')

@section('title', 'Free subdomain rules')

@section('content')
<section class="section-tight">
    <div class="wrap" style="max-width: 760px;">
        <span class="eyebrow">Rules</span>
        <h1 style="margin-top: 10px; font-size: 34px;">Free subdomain rules</h1>
        <p class="muted" style="margin-top: 10px;">Free subdomains under {{ implode(', ', $bases) ?: 'netly.im' }} come free with a hosting plan. They are for small sites, tests and personal projects. By using one, you agree to these rules.</p>

        <div class="card" style="margin-top: 20px;">
            <h2 style="font-size: 20px; margin-top: 0;">You must not use a free subdomain for:</h2>
            <ul class="plan-features" style="margin-top: 12px;">
                <li>Phishing, fake login pages or stealing passwords and payment details.</li>
                <li>Scams, fraud, fake shops or false payment requests.</li>
                <li>Malware, harmful downloads or hacking tools.</li>
                <li>Pretending to be another brand, bank, company or person.</li>
                <li>Spam, bulk email or illegal content.</li>
            </ul>

            <h2 style="font-size: 20px; margin-top: 24px;">Other rules:</h2>
            <ul class="plan-features" style="margin-top: 12px;">
                <li>Your account must have a verified email address.</li>
                <li>There is a limit on the number of free subdomains per account. The Free plan has the smaller limit.</li>
                <li>Some names are reserved for us and for system services. Brand and payment names are not allowed.</li>
                <li>Use only letters, numbers and hyphens in the name.</li>
                <li>You can rename or remove your subdomain from the dashboard.</li>
            </ul>

            <h2 style="font-size: 20px; margin-top: 24px;">Enforcement:</h2>
            <p class="muted" style="margin-top: 10px;">We can suspend or remove a subdomain at any time when it breaks these rules or when someone reports it. The name then becomes free again. We keep a log of subdomain orders, including the IP address, to handle abuse.</p>

            <div class="form-actions" style="margin-top: 20px;">
                <a href="{{ route('subdomains.report') }}" class="btn btn-light">Report a subdomain</a>
                <a href="{{ route('hosting.index') }}" class="btn btn-outline">See hosting plans</a>
            </div>
        </div>

        @include('partials.ad', ['slot' => 'banner'])
    </div>
</section>
@endsection
