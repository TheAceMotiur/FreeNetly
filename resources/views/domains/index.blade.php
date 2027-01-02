@extends('layouts.app')

@section('title', 'Domain Names')

@section('meta_description', 'Search and register a domain name with FreeNetly. Clear prices for popular extensions.')
@section('canonical', route('domains.index'))

@section('content')
<section class="page-header">
    <div class="wrap">
        <span class="eyebrow">Domain names</span>
        <h1>Claim your corner of the internet.</h1>
        <p>Search a name. We check every extension at once. Free WHOIS privacy on every registration.</p>

        <form method="GET" action="{{ route('domains.index') }}" class="search-bar" style="margin-top: 30px; max-width: 660px;" role="search">
            <svg class="search-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M20 20l-3.5-3.5"/></svg>
            <input type="text" name="q" value="{{ $rawQuery }}" placeholder="Type a name — e.g. youridea" autocomplete="off" aria-label="Domain name" autofocus>
            <button type="submit" class="btn btn-light">Search</button>
        </form>
    </div>
</section>

<section class="section-tight">
    <div class="wrap">
        @if ($error)
            <div class="alert alert-error" role="alert">{{ $error }}</div>
        @endif

        @if ($errors->any())
            <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
        @endif

        @if (! empty($notice))
            <div class="alert" role="status">{{ $notice }}</div>
        @endif

        @if (! empty($results))
            <div class="results">
                @foreach ($results as $result)
                    <div class="result-row">
                        <div class="result-name">
                            {{ $result['full'] }}
                            <small>{{ $result['label'] }} · first year, then renews at ${{ number_format($result['renewal_price'] ?? $result['price'], 2) }}/yr</small>
                        </div>
                        <div class="result-side">
                            @if ($result['available'])
                                <span class="badge badge-active">Available</span>
                                <span class="result-price">${{ number_format($result['price'], 2) }}/yr</span>
                                <form method="POST" action="{{ route('cart.domains.add') }}">
                                    @csrf
                                    <input type="hidden" name="name" value="{{ $result['name'] }}">
                                    <input type="hidden" name="tld" value="{{ $result['tld'] }}">
                                    <button type="submit" class="btn btn-light btn-sm">Add to cart</button>
                                </form>
                            @else
                                <span class="badge badge-cancelled">Taken</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @if (! empty($suggestions))
                <div style="margin-top: 26px;">
                    <h3 style="font-size: 16px; margin-bottom: 10px;">Close name ideas</h3>
                    <p class="hint" style="margin-bottom: 12px;">{{ $query }} is taken in at least one extension. These names are free:</p>
                    <div class="results">
                        @foreach ($suggestions as $idea)
                            <div class="result-row">
                                <div class="result-name">
                                    {{ $idea['full'] }}
                                    <small>{{ $idea['label'] }} · first year</small>
                                </div>
                                <div class="result-side">
                                    <span class="badge badge-active">Available</span>
                                    <span class="result-price">${{ number_format($idea['price'], 2) }}/yr</span>
                                    <form method="POST" action="{{ route('cart.domains.add') }}">
                                        @csrf
                                        <input type="hidden" name="name" value="{{ $idea['name'] }}">
                                        <input type="hidden" name="tld" value="{{ $idea['tld'] }}">
                                        <button type="submit" class="btn btn-light btn-sm">Add to cart</button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        @elseif ($rawQuery !== '' && ! $error)
            <div class="card empty">No results. Try another name.</div>
        @elseif (! $rawQuery)
            <div class="card" style="padding: 30px 28px;">
                <span class="eyebrow">How it works</span>
                <p class="muted" style="margin-top: 16px; max-width: 620px;">Type a name above, with or without an extension. We show which endings are free. Buy one and it is reserved for you right away. Enter the registrant details at checkout. An administrator confirms the order and your domain is registered.</p>
                @if (! $registrarConfigured)
                    <p class="hint" style="margin-top: 12px;">Availability comes from our own records right now. Connect NameSilo in the admin panel to check names live at the registrar.</p>
                @endif
            </div>
        @endif
    </div>
</section>

@include('partials.ad', ['slot' => 'banner'])

<section class="section" id="pricing">
    <div class="wrap">
        <div class="section-head">
            <span class="eyebrow">Price list</span>
            <h2>All extensions.</h2>
            <p>One-year registration prices in USD. Every domain includes free DNS management.</p>
        </div>

        <div class="tld-grid">
            @foreach ($tlds as $tld => $info)
                <div class="tld-cell">
                    <span>
                        <span class="tld">.{{ $tld }}</span>
                        <span class="tld-label">{{ $info['label'] }}</span>
                    </span>
                    <span class="tld-price">${{ number_format($info['price'], 2) }}/yr</span>
                </div>
            @endforeach
        </div>
    </div>
</section>

@include('partials.ad', ['slot' => 'banner'])
@endsection
