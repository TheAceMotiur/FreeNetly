<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin') — OneNetly Admin</title>
    <meta name="robots" content="noindex">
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
    <link rel="stylesheet" href="/css/app.css?v=8">
</head>
<body>
    <div class="admin-shell">
        <aside class="admin-side">
            <a href="{{ route('admin.dashboard') }}" class="brand">
                <span class="brand-mark">/</span> OneNetly <span class="admin-tag">Admin</span>
            </a>

            <form method="GET" action="{{ route('admin.search') }}" style="margin: 0 0 12px;">
                <input type="search" name="q" value="{{ request()->routeIs('admin.search') ? request('q') : '' }}" class="input" placeholder="Search everything" aria-label="Search everything" style="width: 100%; font-size: 13px; padding: 8px 10px;">
            </form>

            <nav class="admin-nav" aria-label="Admin">
                <span class="group-label">Overview</span>
                <a href="{{ route('admin.dashboard') }}" class="admin-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>
                <a href="{{ route('admin.reports.index') }}" class="admin-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">Reports</a>

                <span class="group-label">Manage</span>
                <a href="{{ route('admin.plans.index') }}" class="admin-link {{ request()->routeIs('admin.plans.*') ? 'active' : '' }}">Hosting plans</a>
                <a href="{{ route('admin.addons.index') }}" class="admin-link {{ request()->routeIs('admin.addons.*') ? 'active' : '' }}">Add-ons</a>
                <a href="{{ route('admin.orders.index') }}" class="admin-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">Orders</a>
                <a href="{{ route('admin.domains.index') }}" class="admin-link {{ request()->routeIs('admin.domains.*') ? 'active' : '' }}">Domains</a>
                <a href="{{ route('admin.hosting-accounts.index') }}" class="admin-link {{ request()->routeIs('admin.hosting-accounts.*') ? 'active' : '' }}">Hosting accounts</a>
                <a href="{{ route('admin.customers.index') }}" class="admin-link {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">Customers</a>
                <a href="{{ route('admin.invoices.index') }}" class="admin-link {{ request()->routeIs('admin.invoices.*') ? 'active' : '' }}">Invoices</a>
                <a href="{{ route('admin.refunds.index') }}" class="admin-link {{ request()->routeIs('admin.refunds.*') ? 'active' : '' }}">Refund requests</a>
                <a href="{{ route('admin.transfers.index') }}" class="admin-link {{ request()->routeIs('admin.transfers.*') ? 'active' : '' }}">Domain transfers</a>
                <a href="{{ route('admin.tickets.index') }}" class="admin-link {{ request()->routeIs('admin.tickets.*') ? 'active' : '' }}">Tickets</a>
                <a href="{{ route('admin.discounts.index') }}" class="admin-link {{ request()->routeIs('admin.discounts.*') ? 'active' : '' }}">Promo codes</a>
                <a href="{{ route('admin.articles.index') }}" class="admin-link {{ request()->routeIs('admin.articles.*') ? 'active' : '' }}">Help articles</a>
                <a href="{{ route('admin.announcements.index') }}" class="admin-link {{ request()->routeIs('admin.announcements.*') ? 'active' : '' }}">Announcements</a>

                <span class="group-label">System</span>
                <a href="{{ route('admin.health.index') }}" class="admin-link {{ request()->routeIs('admin.health.*') ? 'active' : '' }}">Health &amp; backups</a>
                <a href="{{ route('admin.activity.index') }}" class="admin-link {{ request()->routeIs('admin.activity.*') ? 'active' : '' }}">Activity log</a>
                <a href="{{ route('admin.emails.index') }}" class="admin-link {{ request()->routeIs('admin.emails.*') ? 'active' : '' }}">Email log</a>
                <a href="{{ route('admin.email-templates.index') }}" class="admin-link {{ request()->routeIs('admin.email-templates.*') ? 'active' : '' }}">Email templates</a>
                <a href="{{ route('admin.status.index') }}" class="admin-link {{ request()->routeIs('admin.status.*') ? 'active' : '' }}">Status page</a>
                <a href="{{ route('admin.monitors.index') }}" class="admin-link {{ request()->routeIs('admin.monitors.*') ? 'active' : '' }}">Uptime monitors</a>
                <a href="{{ route('admin.integrations.index') }}" class="admin-link {{ request()->routeIs('admin.integrations.*') ? 'active' : '' }}">Integrations</a>
                <a href="{{ route('admin.settings.index') }}" class="admin-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">Settings</a>
            </nav>

            <div class="admin-side-foot">
                <p class="admin-user">{{ auth()->user()->email }} · {{ auth()->user()->roleLabel() }}</p>
                <a href="{{ route('home') }}" class="btn btn-outline btn-sm">View site</a>
                <button type="button" class="theme-toggle" data-theme-toggle aria-label="Switch light or dark mode" title="Switch light or dark mode">
                    <svg class="icon-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>
                    <svg class="icon-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79z"/></svg>
                </button>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="btn btn-outline btn-sm">Log out</button>
                </form>
            </div>
        </aside>

        <main class="admin-main">
            @if (session('status'))
                <div class="alert alert-success" role="status">{{ session('status') }}</div>
            @endif
            @if (session('error'))
                <div class="alert alert-error" role="alert">{{ session('error') }}</div>
            @endif
            @if ($errors->any())
                <div class="alert alert-error" role="alert">
                    <div>
                        @foreach ($errors->all() as $error)
                            <div>{{ $error }}</div>
                        @endforeach
                    </div>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
    <script>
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
