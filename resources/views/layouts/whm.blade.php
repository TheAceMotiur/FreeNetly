<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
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
    <button type="button" class="menu-btn whm-menu-btn" id="whmMenuButton" aria-label="Open menu" aria-controls="whmSidebar" aria-expanded="false">
        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true">
            <path d="M4 7h16M4 12h16M4 17h16"/>
        </svg>
    </button>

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

<div class="overlay" id="whmOverlay" hidden></div>

<div class="whm-shell">
    <aside class="whm-side" id="whmSidebar" aria-label="Admin menu">
        <div class="whm-side-head">
            <span class="whm-drawer-title">WHM menu</span>
            <button type="button" class="side-close whm-side-close" id="whmSideClose" aria-label="Close menu">
                <x-icon name="close" />
            </button>
        </div>

        <nav>
            <details class="nav-group{{ request()->routeIs('admin.index') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="home" /> Overview</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ $adminBase }}/admin" class="{{ request()->routeIs('admin.index') ? 'active' : '' }}">
                        <x-icon name="home" /> Server home
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('accounts.*', 'resellers.*', 'users.*', 'hosting-packages.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="users" /> Accounts</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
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
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('admin.dns.*', 'admin.mail.*', 'admin.mail-delivery.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="mail" /> Domains and e-mail</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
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
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('admin.databases.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="database" /> Database</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    @if (is_file((string) config('panel.phpmyadmin_index')))
                        <a href="{{ $adminBase }}/phpmyadmin-signon" target="_blank" rel="noopener">
                            <x-icon name="database" /> phpMyAdmin &#8599;
                        </a>
                    @endif
                    <a href="{{ $adminBase }}/admin/databases" class="{{ request()->routeIs('admin.databases.index') ? 'active' : '' }}">
                        <x-icon name="database" /> Databases
                    </a>
                    <a href="{{ $adminBase }}/admin/databases/wizard" class="{{ request()->routeIs('admin.databases.wizard*') ? 'active' : '' }}">
                        <x-icon name="database" /> Database Wizard
                    </a>
                    <a href="{{ $adminBase }}/admin/databases/remote" class="{{ request()->routeIs('admin.databases.remote*') ? 'active' : '' }}">
                        <x-icon name="server" /> Remote Database
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('admin.services.*', 'admin.terminal.*', 'admin.php-selector.*', 'admin.backups.*', 'admin.cron.*', 'packages.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="server" /> Server</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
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
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('admin.security.*', 'admin.firewall.*', 'admin.certificate.*', 'admin.ssl.*', 'admin.api.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="shield" /> Security</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ $adminBase }}/admin/security" class="{{ request()->routeIs('admin.security.*') ? 'active' : '' }}">
                        <x-icon name="shield" /> Administrator security
                    </a>
                    <a href="{{ $adminBase }}/admin/firewall" class="{{ request()->routeIs('admin.firewall.*') ? 'active' : '' }}">
                        <x-icon name="shield" /> Firewall and bans
                    </a>
                    <a href="{{ $adminBase }}/admin/ssl" class="{{ request()->routeIs('admin.ssl.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> SSL / HTTPS
                    </a>
                    <a href="{{ $adminBase }}/admin/certificate" class="{{ request()->routeIs('admin.certificate.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> Panel certificate
                    </a>
                    <a href="{{ $adminBase }}/admin/api" class="{{ request()->routeIs('admin.api.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> API tokens
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('panel-update.*', 'admin.tasks.*', 'admin.logs', 'activity.*', 'license.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="clock" /> Maintenance</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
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
                    <a href="{{ route('license.show') }}" class="{{ request()->routeIs('license.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> License
                    </a>
                </div>
            </details>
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

        @if (! empty($licenseNotice))
            <div class="notice">{{ $licenseNotice }}</div>
        @endif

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
        var sidebar = document.getElementById('whmSidebar');
        var overlay = document.getElementById('whmOverlay');
        var button = document.getElementById('whmMenuButton');
        var closeButton = document.getElementById('whmSideClose');

        if (!sidebar || !overlay || !button) {
            return;
        }

        var mobile = window.matchMedia('(max-width: 900px)');
        var groups = sidebar.querySelectorAll('.nav-group');

        function syncGroups() {
            groups.forEach(function (group) {
                group.open = !mobile.matches || group.classList.contains('is-active');
            });

            if (!mobile.matches && sidebar.classList.contains('open')) {
                setOpen(false);
            }
        }

        function setOpen(open) {
            sidebar.classList.toggle('open', open);
            overlay.hidden = !open;
            document.body.classList.toggle('nav-open', open);
            button.setAttribute('aria-expanded', open ? 'true' : 'false');
        }

        syncGroups();

        if (mobile.addEventListener) {
            mobile.addEventListener('change', syncGroups);
        } else if (mobile.addListener) {
            mobile.addListener(syncGroups);
        }

        button.addEventListener('click', function () {
            setOpen(!sidebar.classList.contains('open'));
        });

        if (closeButton) {
            closeButton.addEventListener('click', function () {
                setOpen(false);
            });
        }

        overlay.addEventListener('click', function () {
            setOpen(false);
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && sidebar.classList.contains('open')) {
                setOpen(false);
            }
        });

        sidebar.querySelectorAll('nav a').forEach(function (link) {
            link.addEventListener('click', function () {
                setOpen(false);
            });
        });

        sidebar.querySelectorAll('.nav-group > .nav-label').forEach(function (summary) {
            summary.addEventListener('click', function (event) {
                if (!mobile.matches) {
                    event.preventDefault();
                    return;
                }

                var group = summary.parentElement;

                if (!group.open) {
                    groups.forEach(function (other) {
                        if (other !== group) {
                            other.open = false;
                        }
                    });
                }
            });
        });
    })();

    (function () {
        var search = document.getElementById('toolSearch');

        if (!search) {
            return;
        }

        var sidebar = document.getElementById('whmSidebar');

        function filterSidebar(needle) {
            if (!sidebar) {
                return;
            }

            sidebar.querySelectorAll('.nav-group').forEach(function (group) {
                var shown = 0;

                group.querySelectorAll('a').forEach(function (link) {
                    var label = (link.textContent || '') + ' ' + (link.getAttribute('title') || '');
                    var match = needle === '' || label.toLowerCase().indexOf(needle) !== -1;
                    link.hidden = !match;
                    if (match) {
                        shown++;
                    }
                });

                group.hidden = shown === 0;
                if (needle !== '' && shown > 0) {
                    group.open = true;
                }
            });
        }

        function applySearch() {
            var needle = search.value.trim().toLowerCase();
            var visible = 0;
            var sections = document.querySelectorAll('.tool-section');

            filterSidebar(needle);

            sections.forEach(function (section) {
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
                empty.style.display = sections.length > 0 && visible === 0 ? '' : 'none';
            }
        }

        search.addEventListener('input', applySearch);

        search.addEventListener('keydown', function (event) {
            if (event.key !== 'Enter' || !sidebar) {
                return;
            }

            var first = sidebar.querySelector('.nav-group:not([hidden]) a:not([hidden])');

            if (first) {
                event.preventDefault();
                first.click();
            }
        });
    })();
</script>
</body>
</html>
