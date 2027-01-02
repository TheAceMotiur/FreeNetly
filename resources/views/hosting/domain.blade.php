@extends('layouts.app')

@section('title', 'Domain settings')

@section('content')
<section class="section-tight">
    <div class="wrap" style="max-width: 760px;">
        <span class="eyebrow">Hosting</span>
        <h1 style="margin-top: 10px; font-size: 34px;">Domain settings</h1>
        <p class="muted" style="margin-top: 10px;">Change the domain of your hosting account, or remove a free subdomain. Your site files stay in place.</p>

        <div class="card" style="margin-top: 20px;">
            <div class="field">
                <label>Current domain</label>
                <div class="mono" style="font-size: 18px; font-weight: 600;">{{ $account->domain }}</div>
                @if ($isSubdomain)
                    <span class="badge badge-active">Free subdomain</span>
                @endif
            </div>

            <form method="POST" action="{{ route('hosting.domain.update', $account) }}" style="margin-top: 18px;">
                @csrf
                <div class="form-grid">
                    @if ($bases !== [] && \App\Support\Subdomains::enabled())
                        <div class="field">
                            <label for="subdomain">Free subdomain name</label>
                            <input id="subdomain" type="text" name="subdomain" value="{{ old('subdomain', $isSubdomain ? (\App\Support\Subdomains::split((string) $account->domain)['label'] ?? '') : '') }}" class="input" maxlength="30" placeholder="mysite" autocomplete="off">
                        </div>
                        <div class="field">
                            <label for="subdomain_base">Subdomain ending</label>
                            <select id="subdomain_base" name="subdomain_base" class="select">
                                @foreach ($bases as $base)
                                    <option value="{{ $base }}" @selected(old('subdomain_base', \App\Support\Subdomains::split((string) $account->domain)['base'] ?? ($bases[0] ?? '')) === $base)>{{ $base }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif
                    <div class="field full">
                        <label for="domain">Or your own domain</label>
                        <input id="domain" type="text" name="domain" value="{{ old('domain') }}" class="input" maxlength="253" placeholder="yourname.com" autocomplete="off">
                        <p class="hint">Fill in one option only. If you use your own domain, point its DNS to our hosting server before you change it.</p>
                    </div>
                </div>
                @error('subdomain') <p class="error-text">{{ $message }}</p> @enderror
                @error('domain') <p class="error-text">{{ $message }}</p> @enderror
                <div class="form-actions">
                    <button type="submit" class="btn btn-light">Change domain</button>
                    <a href="{{ route('dashboard') }}" class="btn btn-outline">Back to dashboard</a>
                </div>
            </form>
        </div>

        @if ($isSubdomain)
            <div class="card" style="margin-top: 18px;">
                <span class="eyebrow">Remove</span>
                <h2 style="margin-top: 10px; font-size: 22px;">Remove this free subdomain</h2>
                <p class="muted" style="margin-top: 8px;">This cancels the hosting order and removes the site for {{ $account->domain }}. The name becomes free for others. This cannot be undone.</p>
                <form method="POST" action="{{ route('hosting.domain.remove', $account) }}" style="margin-top: 14px;" onsubmit="return confirm('Remove {{ $account->domain }}? This cancels the hosting order and cannot be undone.');">
                    @csrf
                    <button type="submit" class="btn btn-danger">Remove free subdomain</button>
                </form>
            </div>
        @endif

        <p class="hint" style="margin-top: 14px;">Read the <a href="{{ route('subdomains.rules') }}" style="text-decoration: underline;">free subdomain rules</a>, or <a href="{{ route('subdomains.report') }}" style="text-decoration: underline;">report abuse</a>.</p>
    </div>
</section>
@endsection
