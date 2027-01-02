<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @php
        $seoTitle = trim($__env->yieldContent('title'));
        $seoTitle = $seoTitle !== '' ? $seoTitle : 'Hosting and domains without the friction';
        $seoDescription = trim($__env->yieldContent('meta_description'));

        if ($seoDescription === '') {
            $seoDescription = trim((string) \App\Support\Settings::get('seo_default_description', ''));
        }

        $seoDescription = $seoDescription !== '' ? $seoDescription : 'FreeNetly sells fast web hosting and domain names with no hidden fees.';
        $seoCanonical = trim($__env->yieldContent('canonical'));
        $seoCanonical = $seoCanonical !== '' ? $seoCanonical : url()->current();

        if ($seoCanonical === url('/')) {
            // The home page canonical ends with a slash, as search engines expect.
            $seoCanonical .= '/';
        }
        $seoImage = trim($__env->yieldContent('og_image'));

        if ($seoImage === '') {
            $seoImage = trim((string) \App\Support\Settings::get('seo_og_image', ''));
        }

        if ($seoImage !== '' && str_starts_with($seoImage, '/')) {
            $seoImage = url($seoImage);
        }

        $seoGoogle = trim((string) \App\Support\Settings::get('seo_google_verification', ''));
        $seoBing = trim((string) \App\Support\Settings::get('seo_bing_verification', ''));
        $seoTwitter = trim((string) \App\Support\Settings::get('seo_twitter_handle', ''));

        if ($seoTwitter !== '' && ! str_starts_with($seoTwitter, '@')) {
            $seoTwitter = '@'.$seoTwitter;
        }

        $seoType = trim($__env->yieldContent('og_type'));
        $seoType = $seoType !== '' ? $seoType : 'website';
        $seoRobots = trim($__env->yieldContent('robots'));
        $privateRoutes = [
            'dashboard',
            'invoices.*',
            'tickets.*',
            'profile.*',
            'api-keys.*',
            'cart.*',
            'login*',
            'register',
            'password.*',
            'verification.*',
            'domains.checkout',
            'domains.transfer.*',
            'domains.manage',
            'domains.sync',
            'domains.dns.*',
            'domains.nameservers',
            'domains.lock',
            'domains.privacy',
            'domains.auto-renew',
            'domains.auth-code',
            'hosting.change*',
            'renewals.*',
            'refunds.*',
            'orders.*',
            'transfers.*',
        ];
        $isPrivatePage = request()->routeIs(...$privateRoutes);
    @endphp
    <title>{{ $seoTitle }} — FreeNetly</title>
    <meta name="description" content="{{ $seoDescription }}">
    <meta name="robots" content="{{ $isPrivatePage ? 'noindex, nofollow' : ($seoRobots !== '' ? $seoRobots : 'index, follow') }}">
    <link rel="canonical" href="{{ $seoCanonical }}">
    <meta property="og:site_name" content="FreeNetly">
    <meta property="og:type" content="{{ $seoType }}">
    <meta property="og:title" content="{{ $seoTitle }} — FreeNetly">
    <meta property="og:description" content="{{ $seoDescription }}">
    <meta property="og:url" content="{{ $seoCanonical }}">
    @if ($seoImage !== '')
        <meta property="og:image" content="{{ $seoImage }}">
    @endif
    <meta name="twitter:card" content="{{ $seoImage !== '' ? 'summary_large_image' : 'summary' }}">
    <meta name="twitter:title" content="{{ $seoTitle }} — FreeNetly">
    <meta name="twitter:description" content="{{ $seoDescription }}">
    @if ($seoImage !== '')
        <meta name="twitter:image" content="{{ $seoImage }}">
    @endif
    @if ($seoTwitter !== '')
        <meta name="twitter:site" content="{{ $seoTwitter }}">
    @endif
    @if ($seoGoogle !== '')
        <meta name="google-site-verification" content="{{ $seoGoogle }}">
    @endif
    @if ($seoBing !== '')
        <meta name="msvalidate.01" content="{{ $seoBing }}">
    @endif
    @if (! $isPrivatePage)
        <script type="application/ld+json">{!! \App\Support\Seo::json([\App\Support\Seo::organization(), \App\Support\Seo::website()]) !!}</script>
    @endif
    @stack('jsonld')
    @php
        $isAdPage = request()->routeIs(...\App\Support\Ads::CONTENT_ROUTES);
        $adsenseClient = \App\Support\Ads::shouldShow($isAdPage) ? \App\Support\Ads::client() : '';
    @endphp
    @if ($adsenseClient !== '')
        <meta name="google-adsense-account" content="{{ $adsenseClient }}">
        <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client={{ $adsenseClient }}" crossorigin="anonymous"></script>
    @endif
    <link rel="icon" href="/favicon.ico" sizes="32x32">
    <link rel="icon" type="image/svg+xml" href="/favicon.svg">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|jetbrains-mono:400,500" rel="stylesheet">
    <script>
        (function () {
            var theme = null;
            try { theme = localStorage.getItem('theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = 'light';
            }
            document.documentElement.setAttribute('data-theme', theme);
        })();
    </script>
    <link rel="stylesheet" href="/css/app.css?v=13">
</head>
<body>
    <header class="site-header">
        <nav class="wrap nav" aria-label="Main">
            <a href="{{ route('home') }}" class="brand">
                <span class="brand-mark">/</span> FreeNetly
            </a>

            <div class="nav-links">
                <a href="{{ route('hosting.index') }}" class="nav-link {{ request()->routeIs('hosting.*') ? 'active' : '' }}">Hosting</a>
                <a href="{{ route('domains.index') }}" class="nav-link {{ request()->routeIs('domains.*') ? 'active' : '' }}">Domains</a>
                @auth
                    <a href="{{ route('invoices.index') }}" class="nav-link {{ request()->routeIs('invoices.*') ? 'active' : '' }}">Invoices</a>
                    <a href="{{ route('tickets.index') }}" class="nav-link {{ request()->routeIs('tickets.*') ? 'active' : '' }}">Support</a>
                    @if (auth()->user()->is_admin)
                        <a href="{{ route('admin.dashboard') }}" class="nav-link {{ request()->routeIs('admin.*') ? 'active' : '' }}">Admin</a>
                    @endif
                @endauth
            </div>

            <div class="nav-right">
                @php($cartCount = \App\Support\Cart::count())
                <a href="{{ route('cart.index') }}" class="nav-link {{ request()->routeIs('cart.*') ? 'active' : '' }}">Cart @if ($cartCount > 0)<span class="badge badge-white">{{ $cartCount }}</span>@endif</a>
                @auth
                    <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>
                    <a href="{{ route('profile.edit') }}" class="nav-user" title="Your profile">{{ auth()->user()->name }}</a>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-outline btn-sm">Log out</button>
                    </form>
                @else
                    <a href="{{ route('login') }}" class="btn btn-outline btn-sm">Log in</a>
                    <a href="{{ route('register') }}" class="btn btn-light btn-sm">Get started</a>
                @endauth
                <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch light or dark mode" title="Switch light or dark mode">
                    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
            </div>

            <button type="button" class="mobile-menu-btn" data-mobile-menu aria-controls="mobile-panel" aria-expanded="false" aria-label="Open menu">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M4 7h16M4 12h16M4 17h16"/></svg>
            </button>
        </nav>

    </header>

    <div class="mobile-overlay" data-mobile-overlay></div>
    <aside class="mobile-side" id="mobile-panel" aria-label="Site menu">
        <div class="mobile-side-head">
            <a href="{{ route('home') }}" class="brand">
                <span class="brand-mark">/</span> FreeNetly
            </a>
            <button type="button" class="admin-close" data-mobile-close aria-label="Close menu">
                <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>

        <nav class="mobile-side-nav" aria-label="Mobile">
            <details class="mobile-group" open>
                <summary class="{{ request()->routeIs('hosting.*', 'domains.*', 'cart.*') ? 'has-active' : '' }}">Explore</summary>
                <div class="mobile-sub">
                    <a href="{{ route('hosting.index') }}" class="mobile-link {{ request()->routeIs('hosting.*') ? 'active' : '' }}">Web hosting</a>
                    <a href="{{ route('domains.index') }}" class="mobile-link {{ request()->routeIs('domains.*') ? 'active' : '' }}">Domain names</a>
                    <a href="{{ route('cart.index') }}" class="mobile-link {{ request()->routeIs('cart.*') ? 'active' : '' }}">
                        Cart
                        @if ($cartCount > 0)
                            <span class="badge badge-white">{{ $cartCount }}</span>
                        @endif
                    </a>
                </div>
            </details>

            @auth
                <details class="mobile-group" open>
                    <summary class="{{ request()->routeIs('dashboard', 'invoices.*', 'tickets.*', 'profile.*', 'admin.*') ? 'has-active' : '' }}">Account</summary>
                    <div class="mobile-sub">
                        <a href="{{ route('dashboard') }}" class="mobile-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">Dashboard</a>
                        <a href="{{ route('invoices.index') }}" class="mobile-link {{ request()->routeIs('invoices.*') ? 'active' : '' }}">Invoices</a>
                        <a href="{{ route('tickets.index') }}" class="mobile-link {{ request()->routeIs('tickets.*') ? 'active' : '' }}">Support</a>
                        <a href="{{ route('profile.edit') }}" class="mobile-link {{ request()->routeIs('profile.*') ? 'active' : '' }}">Profile</a>
                        @if (auth()->user()->isStaff())
                            <a href="{{ route('admin.dashboard') }}" class="mobile-link {{ request()->routeIs('admin.*') ? 'active' : '' }}">Admin panel</a>
                        @endif
                    </div>
                </details>
            @endauth
        </nav>

        <div class="mobile-side-foot">
            @auth
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline">Log out</button>
                </form>
            @else
                <div class="mobile-foot-row">
                    <a href="{{ route('login') }}" class="btn btn-outline">Log in</a>
                    <a href="{{ route('register') }}" class="btn btn-light">Get started</a>
                </div>
            @endauth
        </div>
    </aside>

    <main>
        @if (session('impersonator_id'))
            <div class="wrap" style="padding-top: 16px;">
                <div class="alert alert-error" role="status" style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
                    <span>Staff view: you are logged in as {{ auth()->user()->name }} ({{ auth()->user()->email }}).</span>
                    <form method="POST" action="{{ route('impersonate.stop') }}">
                        @csrf
                        <button type="submit" class="btn btn-dark btn-sm">Return to admin</button>
                    </form>
                </div>
            </div>
        @endif
        <div class="wrap">
            @auth
                @if (! auth()->user()->hasVerifiedEmail())
                    <div class="alert alert-error" role="alert">
                        Your email address is not verified. <a href="{{ route('verification.notice') }}" style="text-decoration: underline;">Verify it now</a> so you can place new orders.
                    </div>
                @endif
            @endauth
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any() && ! request()->routeIs('login', 'register'))
                <div class="alert alert-error" role="alert">{{ $errors->first() }}</div>
            @endif
        </div>

        @yield('content')
    </main>

    <footer class="site-footer">
        <div class="wrap">
            <div class="footer-grid">
                <div class="footer-brand">
                    <a href="{{ route('home') }}" class="brand">
                        <span class="brand-mark">/</span> FreeNetly
                    </a>
                    <p class="footer-blurb">Fast web hosting and domain names for people who build things. No hidden fees, no upsell maze.</p>
                </div>
                <div class="footer-col">
                    <h4>Product</h4>
                    <ul>
                        <li><a href="{{ route('hosting.index') }}">Web hosting</a></li>
                        <li><a href="{{ route('domains.index') }}">Domain names</a></li>
                        <li><a href="{{ route('compare') }}">Free vs paid hosting</a></li>
                        <li><a href="{{ route('showcase.index') }}">Showcase</a></li>
                        <li><a href="{{ route('kb.index') }}">Help center</a></li>
                        <li><a href="{{ route('faq.index') }}">FAQ</a></li>
                        <li><a href="{{ route('home') }}#features">Features</a></li>
                    </ul>
                </div>
                <div class="footer-col">
                    <h4>Account</h4>
                    <ul>
                        @auth
                            <li><a href="{{ route('dashboard') }}">Dashboard</a></li>
                            <li><a href="{{ route('profile.edit') }}">Profile</a></li>
                            <li><a href="{{ route('invoices.index') }}">Invoices</a></li>
                            <li><a href="{{ route('api-keys.index') }}">API keys</a></li>
                            <li><a href="{{ route('tickets.index') }}">Support tickets</a></li>
                            <li><a href="{{ route('admin.dashboard') }}">Admin panel</a></li>
                        @else
                            <li><a href="{{ route('login') }}">Log in</a></li>
                            <li><a href="{{ route('register') }}">Create account</a></li>
                        @endauth
                    </ul>
                </div>
                <div class="footer-col">
                    <h4>Company</h4>
                    <ul>
                        <li><a href="{{ route('home') }}#features">Why FreeNetly</a></li>
                        <li><a href="{{ route('hosting.index') }}">Pricing</a></li>
                        <li><a href="{{ route('kb.index') }}">Help center</a></li>
                        <li><a href="{{ route('status.index') }}">System status</a></li>
                        <li><a href="{{ route('contact.show') }}">Contact</a></li>
                        <li><a href="{{ route('privacy') }}">Privacy policy</a></li>
                        <li><a href="{{ route('subdomains.rules') }}">Free subdomain rules</a></li>
                        <li><a href="{{ route('subdomains.report') }}">Report abuse</a></li>
                    </ul>
                </div>
            </div>
            <div class="footer-bottom">
                <span>© {{ date('Y') }} FreeNetly. All rights reserved.</span>
                <span>Built for the open web.</span>
            </div>
        </div>
    </footer>
    <script>
        (function () {
            var body = document.body;
            var button = document.querySelector('[data-mobile-menu]');
            var panel = document.getElementById('mobile-panel');
            var overlay = document.querySelector('[data-mobile-overlay]');
            var closeBtn = document.querySelector('[data-mobile-close]');
            if (!button || !panel) return;
            function setOpen(open) {
                body.classList.toggle('site-menu-open', open);
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
                button.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
            }
            button.addEventListener('click', function () {
                setOpen(!body.classList.contains('site-menu-open'));
            });
            if (closeBtn) closeBtn.addEventListener('click', function () { setOpen(false); });
            if (overlay) overlay.addEventListener('click', function () { setOpen(false); });
            panel.querySelectorAll('a').forEach(function (link) {
                link.addEventListener('click', function () { setOpen(false); });
            });
            document.addEventListener('keydown', function (event) {
                if (event.key === 'Escape') setOpen(false);
            });
        })();
        document.querySelectorAll('[data-theme-toggle]').forEach(function (button) {
            button.addEventListener('click', function () {
                var next = document.documentElement.getAttribute('data-theme') === 'light' ? 'dark' : 'light';
                document.documentElement.setAttribute('data-theme', next);
                try { localStorage.setItem('theme', next); } catch (e) {}
            });
        });
    </script>
</body>
</html>
