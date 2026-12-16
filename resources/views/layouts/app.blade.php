<!DOCTYPE html>
<html lang="en" class="@yield('html-class')">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tools') · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
@php
    $adminBase = \App\Services\PanelPorts::adminBase(request());
    $webmailUrl = app(\App\Services\WebmailInstaller::class)->url();
    $phpmyadminInstalled = is_file((string) config('panel.phpmyadmin_index'));
@endphp
<div class="shell">
    <aside class="sidebar" id="sidebar">
        <a class="brand" href="{{ route('dashboard') }}">
            <span class="brand-mark"><x-icon name="grid" /></span>
            <span class="brand-name">FreeNetly</span>
        </a>

        <nav>
            <a href="{{ route('dashboard') }}" class="{{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <x-icon name="home" /> Tools
            </a>

            <div class="nav-label">E-mail</div>
            <a href="{{ route('mail.index') }}" class="{{ request()->routeIs('mail.*') ? 'active' : '' }}">
                <x-icon name="mail" /> E-mail
            </a>
            @if ($webmailUrl !== '')
                <a href="{{ $webmailUrl }}" target="_blank" rel="noopener" title="Open Roundcube webmail in a new tab">
                    <x-icon name="mail" /> Webmail (Roundcube) &#8599;
                </a>
            @endif

            <div class="nav-label">Files</div>
            <a href="{{ route('files.index') }}" class="{{ request()->routeIs('files.*') ? 'active' : '' }}">
                <x-icon name="folder" /> File manager
            </a>
            <a href="{{ route('ftp.index') }}" class="{{ request()->routeIs('ftp.*') ? 'active' : '' }}">
                <x-icon name="users" /> FTP accounts
            </a>
            <a href="{{ route('backups.index') }}" class="{{ request()->routeIs('backups.*') ? 'active' : '' }}">
                <x-icon name="archive" /> Backups
            </a>
            <a href="{{ route('cron.index') }}" class="{{ request()->routeIs('cron.*') ? 'active' : '' }}">
                <x-icon name="clock" /> Cron jobs
            </a>

            <div class="nav-label">Databases</div>
            <a href="{{ route('databases.index') }}" class="{{ request()->routeIs('databases.*') ? 'active' : '' }}">
                <x-icon name="database" /> Databases
            </a>
            @if ($phpmyadminInstalled)
                <a href="{{ \App\Services\PanelPorts::userBase(request()) }}/phpmyadmin-signon" target="_blank" rel="noopener" title="Open phpMyAdmin in a new tab">
                    <x-icon name="database" /> phpMyAdmin &#8599;
                </a>
            @endif

            <div class="nav-label">Domains</div>
            <a href="{{ route('websites.index') }}" class="{{ request()->routeIs('websites.*') ? 'active' : '' }}">
                <x-icon name="globe" /> Websites
            </a>
            <a href="{{ route('parked.index') }}" class="{{ request()->routeIs('parked.*') ? 'active' : '' }}">
                <x-icon name="globe" /> Parked domains
            </a>
            <a href="{{ route('dns.index') }}" class="{{ request()->routeIs('dns.*') ? 'active' : '' }}">
                <x-icon name="server" /> DNS records
            </a>
            <a href="{{ route('wordpress.index') }}" class="{{ request()->routeIs('wordpress.*') ? 'active' : '' }}">
                <x-icon name="document" /> WordPress
            </a>
            <a href="{{ route('php-selector.index') }}" class="{{ request()->routeIs('php-selector.*') ? 'active' : '' }}">
                <x-icon name="document" /> PHP selector
            </a>

            <div class="nav-label">Metrics</div>
            <a href="{{ route('services.index') }}" class="{{ request()->routeIs('services.*') ? 'active' : '' }}">
                <x-icon name="server" /> Services
            </a>

            @if (auth()->user()->isReseller())
                <div class="nav-label">Reseller</div>
                <a href="{{ route('reseller.index') }}" class="{{ request()->routeIs('reseller.*') ? 'active' : '' }}">
                    <x-icon name="users" /> Reseller accounts
                </a>
            @endif

            <div class="nav-label">Account</div>
            <a href="{{ route('account.show') }}" class="{{ request()->routeIs('account.show') ? 'active' : '' }}">
                <x-icon name="users" /> Account
            </a>
            <a href="{{ route('account.activity') }}" class="{{ request()->routeIs('account.activity') ? 'active' : '' }}">
                <x-icon name="list" /> Activity
            </a>
            <a href="{{ route('api-tokens.index') }}" class="{{ request()->routeIs('api-tokens.*') ? 'active' : '' }}">
                <x-icon name="lock" /> API tokens
            </a>
            <a href="{{ route('security.index') }}" class="{{ request()->routeIs('security.*') ? 'active' : '' }}">
                <x-icon name="shield" /> Security
            </a>

            @if (auth()->user()->isAdmin())
                <div class="nav-label">Administration</div>
                <a href="{{ $adminBase }}/admin">
                    <x-icon name="lock" /> Admin panel &#8599;
                </a>
                <a href="{{ $adminBase }}/packages">
                    <x-icon name="box" /> Packages
                </a>
                <a href="{{ $adminBase }}/accounts">
                    <x-icon name="users" /> Accounts
                </a>
                <a href="{{ $adminBase }}/users">
                    <x-icon name="users" /> Panel users
                </a>
                <a href="{{ $adminBase }}/activity">
                    <x-icon name="list" /> Activity log
                </a>
            @endif
        </nav>

        <div class="sidebar-foot">
            <div class="avatar">{{ strtoupper(substr((string) auth()->user()->name, 0, 1)) }}</div>
            <div>
                <div class="foot-mail">{{ auth()->user()->loginName() }}</div>
                <div class="foot-role">{{ ucfirst(auth()->user()->role) }}</div>
            </div>
        </div>
    </aside>

    <div class="overlay" id="overlay" hidden></div>

    <div class="content @yield('content-class')">
        <header class="topbar">
            <button type="button" class="menu-btn" id="menuButton" aria-label="Open menu">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
                    <path d="M4 7h16M4 12h16M4 17h16"/>
                </svg>
            </button>
            <h1>@yield('title', 'Tools')</h1>
            <div class="topbar-actions">@yield('actions')</div>
            <form method="POST" action="{{ route('logout') }}" class="inline">
                @csrf
                <button type="submit" class="btn ghost small">Log out</button>
            </form>
        </header>

        @if (session('status'))
            <div class="flash ok">{{ session('status') }}</div>
        @endif

        @if (session('error'))
            <div class="flash err">{{ session('error') }}</div>
        @endif

        @if ($errors->any())
            <div class="flash err">
                @foreach ($errors->all() as $error)
                    <div>{{ $error }}</div>
                @endforeach
            </div>
        @endif

        @yield('content')
    </div>
</div>

<script>
    document.documentElement.classList.add('js');

    (function () {
        var sidebar = document.getElementById('sidebar');
        var overlay = document.getElementById('overlay');
        var button = document.getElementById('menuButton');

        if (button && sidebar && overlay) {
            button.addEventListener('click', function () {
                sidebar.classList.add('open');
                overlay.hidden = false;
            });

            overlay.addEventListener('click', function () {
                sidebar.classList.remove('open');
                overlay.hidden = true;
            });
        }

        var search = document.getElementById('toolSearch');

        if (search) {
            search.addEventListener('input', function () {
                var needle = search.value.trim().toLowerCase();
                var visible = 0;

                document.querySelectorAll('.tool-section').forEach(function (section) {
                    var shown = 0;

                    section.querySelectorAll('.tool-tile').forEach(function (tile) {
                        var match = needle === '' || tile.textContent.toLowerCase().indexOf(needle) !== -1;
                        tile.hidden = !match;
                        if (match) {
                            shown++;
                        }
                    });

                    section.hidden = shown === 0;
                    if (needle !== '') {
                        section.open = true;
                    }
                    visible += shown;
                });

                var empty = document.getElementById('noTools');
                if (empty) {
                    empty.style.display = visible === 0 ? '' : 'none';
                }
            });
        }
    })();
</script>
</body>
</html>
