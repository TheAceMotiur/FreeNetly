<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Server home') · {{ config('app.name') }} WHM</title>
    @include('partials.styles')
</head>
<body class="whm-body">
@php
    $adminBase = \App\Services\PanelPorts::adminBase(request());
    $webmailUrl = app(\App\Services\WebmailInstaller::class)->url();
@endphp

<header class="whm-top">
    <a class="whm-brand" href="{{ $adminBase }}/admin">
        FreeNetly <span>WHM</span>
    </a>

    <div class="whm-search">
        <x-icon name="search" />
        <input id="toolSearch" type="search" placeholder="Search features" aria-label="Search features" autocomplete="off">
    </div>

    <div class="whm-user">
        <span class="whm-mail">{{ auth()->user()->loginName() }}</span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit" class="whm-logout">Log out</button>
        </form>
    </div>
</header>

<div class="whm-mobile-nav">
    <a href="{{ $adminBase }}/admin">Home</a>
    <a href="{{ $adminBase }}/accounts">Accounts</a>
    <a href="{{ $adminBase }}/admin/resellers">Resellers</a>
    <a href="{{ $adminBase }}/users">Panel users</a>
    <a href="{{ $adminBase }}/hosting-packages">Hosting packages</a>
    <a href="{{ $adminBase }}/admin/dns">DNS zones</a>
    <a href="{{ $adminBase }}/admin/mail">E-mail</a>
    <a href="{{ $adminBase }}/admin/mail-delivery">Mail delivery</a>
    @if ($webmailUrl !== '')
        <a href="{{ $webmailUrl }}" target="_blank" rel="noopener">Webmail</a>
    @endif
    <a href="{{ $adminBase }}/admin/services">Services</a>
    <a href="{{ $adminBase }}/admin/terminal">Terminal</a>
    <a href="{{ route('admin.php-selector.index') }}">PHP selector</a>
    <a href="{{ $adminBase }}/admin/backups">Backups</a>
    <a href="{{ $adminBase }}/admin/cron">Cron jobs</a>
    <a href="{{ $adminBase }}/packages">Software packages</a>
    <a href="{{ $adminBase }}/admin/security">Security</a>
    <a href="{{ $adminBase }}/admin/firewall">Firewall and bans</a>
    <a href="{{ $adminBase }}/admin/certificate">Panel certificate</a>
    <a href="{{ $adminBase }}/admin/api">API tokens</a>
    <a href="{{ $adminBase }}/panel-update">Panel update</a>
    <a href="{{ $adminBase }}/admin/tasks">Slow tasks</a>
    <a href="{{ $adminBase }}/logs">Panel log</a>
    <a href="{{ $adminBase }}/activity">Activity log</a>
</div>

<div class="whm-shell">
    <aside class="whm-side">
        <nav>
            <div class="nav-label">Overview</div>
            <a href="{{ $adminBase }}/admin" class="{{ request()->routeIs('admin.index') ? 'active' : '' }}">
                <x-icon name="home" /> Server home
            </a>

            <div class="nav-label">Accounts</div>
            <a href="{{ $adminBase }}/accounts" class="{{ request()->routeIs('accounts.*') ? 'active' : '' }}">
                <x-icon name="users" /> Accounts
            </a>
            <a href="{{ $adminBase }}/admin/resellers" class="{{ request()->routeIs('resellers.*') ? 'active' : '' }}">
                <x-icon name="users" /> Resellers
            </a>
            <a href="{{ $adminBase }}/users" class="{{ request()->routeIs('users.*') ? 'active' : '' }}">
                <x-icon name="users" /> Panel users
            </a>
            <a href="{{ $adminBase }}/hosting-packages" class="{{ request()->routeIs('hosting-packages.*') ? 'active' : '' }}">
                <x-icon name="box" /> Hosting packages
            </a>

            <div class="nav-label">Domains and e-mail</div>
            <a href="{{ $adminBase }}/admin/dns" class="{{ request()->routeIs('admin.dns.*') ? 'active' : '' }}">
                <x-icon name="server" /> DNS zones
            </a>
            <a href="{{ $adminBase }}/admin/mail" class="{{ request()->routeIs('admin.mail.*') ? 'active' : '' }}">
                <x-icon name="mail" /> E-mail
            </a>
            <a href="{{ $adminBase }}/admin/mail-delivery" class="{{ request()->routeIs('admin.mail-delivery.*') ? 'active' : '' }}">
                <x-icon name="globe" /> Mail delivery
            </a>
            @if ($webmailUrl !== '')
                <a href="{{ $webmailUrl }}" target="_blank" rel="noopener">
                    <x-icon name="mail" /> Webmail (Roundcube) &#8599;
                </a>
            @endif

            <div class="nav-label">Server and databases</div>
            <a href="{{ $adminBase }}/admin/services" class="{{ request()->routeIs('admin.services.*') ? 'active' : '' }}">
                <x-icon name="server" /> Services
            </a>
            <a href="{{ $adminBase }}/admin/terminal" class="{{ request()->routeIs('admin.terminal.*') ? 'active' : '' }}">
                <x-icon name="document" /> Terminal
            </a>
            <a href="{{ route('admin.php-selector.index') }}" class="{{ request()->routeIs('admin.php-selector.*') ? 'active' : '' }}">
                <x-icon name="document" /> PHP selector
            </a>
            <a href="{{ $adminBase }}/admin/backups" class="{{ request()->routeIs('admin.backups.*') ? 'active' : '' }}">
                <x-icon name="archive" /> Backups
            </a>
            <a href="{{ $adminBase }}/admin/cron" class="{{ request()->routeIs('admin.cron.*') ? 'active' : '' }}">
                <x-icon name="clock" /> Cron jobs
            </a>
            <a href="{{ $adminBase }}/packages" class="{{ request()->routeIs('packages.*') ? 'active' : '' }}">
                <x-icon name="box" /> Software packages
            </a>
            @if (is_file((string) config('panel.phpmyadmin_index')))
                <a href="{{ $adminBase }}/phpmyadmin-signon" target="_blank" rel="noopener">
                    <x-icon name="database" /> phpMyAdmin &#8599;
                </a>
            @endif

            <div class="nav-label">Security</div>
            <a href="{{ $adminBase }}/admin/security" class="{{ request()->routeIs('admin.security.*') ? 'active' : '' }}">
                <x-icon name="shield" /> Administrator security
            </a>
            <a href="{{ $adminBase }}/admin/firewall" class="{{ request()->routeIs('admin.firewall.*') ? 'active' : '' }}">
                <x-icon name="shield" /> Firewall and bans
            </a>
            <a href="{{ $adminBase }}/admin/certificate" class="{{ request()->routeIs('admin.certificate.*') ? 'active' : '' }}">
                <x-icon name="lock" /> Panel certificate
            </a>
            <a href="{{ $adminBase }}/admin/api" class="{{ request()->routeIs('admin.api.*') ? 'active' : '' }}">
                <x-icon name="lock" /> API tokens
            </a>

            <div class="nav-label">Maintenance</div>
            <a href="{{ $adminBase }}/panel-update" class="{{ request()->routeIs('panel-update.*') ? 'active' : '' }}">
                <x-icon name="server" /> Panel update
            </a>
            <a href="{{ $adminBase }}/admin/tasks" class="{{ request()->routeIs('admin.tasks.*') ? 'active' : '' }}">
                <x-icon name="list" /> Slow tasks
            </a>
            <a href="{{ $adminBase }}/logs" class="{{ request()->routeIs('admin.logs') ? 'active' : '' }}">
                <x-icon name="document" /> Panel log
            </a>
            <a href="{{ $adminBase }}/activity" class="{{ request()->routeIs('activity.*') ? 'active' : '' }}">
                <x-icon name="list" /> Activity log
            </a>
        </nav>
        <div class="whm-side-foot">
            <span class="whm-ver">FreeNetly WHM {{ config('panel.version') }}</span>
            <span>Server administrator</span>
        </div>
    </aside>

    <main class="whm-main">
        <div class="whm-heading">
            <h1>@yield('title', 'Server home')</h1>
            <div>@yield('actions')</div>
        </div>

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
    </main>
</div>

<script>
    document.documentElement.classList.add('js');

    (function () {
        var search = document.getElementById('toolSearch');

        if (!search) {
            return;
        }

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
    })();
</script>
</body>
</html>
