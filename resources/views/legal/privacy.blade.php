@extends('layouts.app')

@section('title', 'Privacy policy')

@section('meta_description', 'How FreeNetly collects, uses and protects your personal data, and how advertising cookies work on this site.')

@section('canonical', route('privacy'))

@section('content')
<section class="section-tight">
    <div class="wrap" style="max-width: 820px;">
        <span class="eyebrow">Legal</span>
        <h1 style="margin-top: 10px; font-size: 34px;">Privacy policy</h1>
        <p class="muted" style="margin-top: 10px;">This policy explains what data FreeNetly collects, why we collect it and how you can control it.</p>

        <div class="card" style="margin-top: 20px;">
            <h2 style="font-size: 20px; margin-top: 0;">Data we collect</h2>
            <ul class="plan-features" style="margin-top: 12px;">
                <li>Account details: your name, email address and password hash.</li>
                <li>Order and billing details: plans, domains, invoices and payment status. Card payments are handled by our payment provider; we do not store full card numbers.</li>
                <li>Support data: tickets, messages and attachments you send us.</li>
                <li>Technical data: IP address, browser type and server logs, used for security, abuse prevention and to run the service.</li>
            </ul>

            <h2 style="font-size: 20px; margin-top: 24px;">How we use it</h2>
            <p class="muted" style="margin-top: 10px;">We use your data to provide hosting and domains, send order and service emails, answer support requests, prevent fraud and abuse, and keep the service secure. We do not sell your personal data.</p>

            <h2 style="font-size: 20px; margin-top: 24px;">Cookies</h2>
            <p class="muted" style="margin-top: 10px;">We use cookies that are needed to keep you signed in, protect forms and remember your light or dark theme choice.</p>

            <h2 style="font-size: 20px; margin-top: 24px;">Advertising</h2>
            <p class="muted" style="margin-top: 10px;">Public pages of this website can show ads from Google AdSense. Google and its partners may use cookies to show ads based on your earlier visits to this site and other sites. Ads do not show on account, checkout or admin pages, and they do not show to customers with an active paid hosting plan.</p>
            <p class="muted" style="margin-top: 10px;">You can turn off personalized ads in <a href="https://adssettings.google.com" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;" rel="noopener" target="_blank">Google Ads Settings</a>. You can also opt out of some third-party vendor cookies at <a href="https://www.aboutads.info/choices/" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;" rel="noopener" target="_blank">aboutads.info</a>. More detail is on Google's page: <a href="https://policies.google.com/technologies/ads" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;" rel="noopener" target="_blank">How Google uses cookies in advertising</a>.</p>

            <h2 style="font-size: 20px; margin-top: 24px;">Your rights</h2>
            <p class="muted" style="margin-top: 10px;">You can view and update your profile at any time. You can export your data or ask us to delete your account from your profile page. You can also contact us to ask for a copy, correction or deletion of your data.</p>

            <h2 style="font-size: 20px; margin-top: 24px;">Contact</h2>
            <p class="muted" style="margin-top: 10px;">Questions about this policy? <a href="{{ route('contact.show') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Send us a message</a>.</p>
        </div>
    </div>
</section>
@endsection
