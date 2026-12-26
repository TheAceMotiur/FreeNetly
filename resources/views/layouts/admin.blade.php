<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Admin') — OneNetly Admin</title>
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|jetbrains-mono:400,500" rel="stylesheet">
    <link rel="stylesheet" href="/css/app.css?v=4">
</head>
<body>
    <div class="admin-shell">
        <aside class="admin-side">
            <a href="{{ route('admin.dashboard') }}" class="brand">
                <span class="brand-mark">/</span> OneNetly <span class="admin-tag">Admin</span>
            </a>

            <nav class="admin-nav" aria-label="Admin">
                <span class="group-label">Overview</span>
                <a href="{{ route('admin.dashboard') }}" class="admin-link {{ request()->routeIs('admin.dashboard') ? 'active' : '' }}">Dashboard</a>
                <a href="{{ route('admin.reports.index') }}" class="admin-link {{ request()->routeIs('admin.reports.*') ? 'active' : '' }}">Reports</a>

                <span class="group-label">Manage</span>
                <a href="{{ route('admin.plans.index') }}" class="admin-link {{ request()->routeIs('admin.plans.*') ? 'active' : '' }}">Hosting plans</a>
                <a href="{{ route('admin.orders.index') }}" class="admin-link {{ request()->routeIs('admin.orders.*') ? 'active' : '' }}">Orders</a>
                <a href="{{ route('admin.domains.index') }}" class="admin-link {{ request()->routeIs('admin.domains.*') ? 'active' : '' }}">Domains</a>
                <a href="{{ route('admin.hosting-accounts.index') }}" class="admin-link {{ request()->routeIs('admin.hosting-accounts.*') ? 'active' : '' }}">Hosting accounts</a>
                <a href="{{ route('admin.customers.index') }}" class="admin-link {{ request()->routeIs('admin.customers.*') ? 'active' : '' }}">Customers</a>
                <a href="{{ route('admin.invoices.index') }}" class="admin-link {{ request()->routeIs('admin.invoices.*') ? 'active' : '' }}">Invoices</a>
                <a href="{{ route('admin.tickets.index') }}" class="admin-link {{ request()->routeIs('admin.tickets.*') ? 'active' : '' }}">Tickets</a>
                <a href="{{ route('admin.discounts.index') }}" class="admin-link {{ request()->routeIs('admin.discounts.*') ? 'active' : '' }}">Promo codes</a>
                <a href="{{ route('admin.articles.index') }}" class="admin-link {{ request()->routeIs('admin.articles.*') ? 'active' : '' }}">Help articles</a>
                <a href="{{ route('admin.announcements.index') }}" class="admin-link {{ request()->routeIs('admin.announcements.*') ? 'active' : '' }}">Announcements</a>

                <span class="group-label">System</span>
                <a href="{{ route('admin.activity.index') }}" class="admin-link {{ request()->routeIs('admin.activity.*') ? 'active' : '' }}">Activity log</a>
                <a href="{{ route('admin.integrations.index') }}" class="admin-link {{ request()->routeIs('admin.integrations.*') ? 'active' : '' }}">Integrations</a>
                <a href="{{ route('admin.settings.index') }}" class="admin-link {{ request()->routeIs('admin.settings.*') ? 'active' : '' }}">Settings</a>
            </nav>

            <div class="admin-side-foot">
                <p class="admin-user">{{ auth()->user()->email }}</p>
                <a href="{{ route('home') }}" class="btn btn-outline btn-sm">View site</a>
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
</body>
</html>
