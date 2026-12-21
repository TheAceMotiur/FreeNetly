<!DOCTYPE html>
<html lang="en" class="@yield('html-class')">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Tools') · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
@php
    $adminBase = \App\Services\PanelPorts::adminBase(request());
    $webmailUrl = app(\App\Services\WebmailInstaller::class)->url();
    $phpmyadminInstalled = is_file((string) config('panel.phpmyadmin_index'));
    $impersonating = session('impersonate_id') ? \App\Models\User::find(session('impersonate_id')) : null;
@endphp
<div class="shell">
    <aside class="sidebar" id="sidebar" aria-label="Main menu">
        <div class="side-head">
            <a class="brand" href="{{ route('dashboard') }}">
                <span class="brand-mark"><x-icon name="grid" /></span>
                <span class="brand-name">FreeNetly</span>
            </a>
            <button type="button" class="side-close" id="sideClose" aria-label="Close menu">
                <x-icon name="close" />
            </button>
        </div>

        <nav>
            <a href="{{ route('dashboard') }}" class="nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                <x-icon name="home" /> Tools
            </a>

            <details class="nav-group{{ request()->routeIs('mail.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="mail" /> E-mail</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('mail.index') }}" class="{{ request()->routeIs('mail.*') ? 'active' : '' }}">
                        <x-icon name="mail" /> E-mail
                    </a>
                    @if ($webmailUrl !== '')
                        <a href="{{ $webmailUrl }}" target="_blank" rel="noopener" title="Open Roundcube webmail in a new tab">
                            <x-icon name="mail" /> Webmail (Roundcube) &#8599;
                        </a>
                    @endif
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('files.*', 'backups.*', 'cron.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="folder" /> Files</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('files.index') }}" class="{{ request()->routeIs('files.*') ? 'active' : '' }}">
                        <x-icon name="folder" /> File manager
                    </a>
                    <a href="{{ route('backups.index') }}" class="{{ request()->routeIs('backups.*') ? 'active' : '' }}">
                        <x-icon name="archive" /> Backups
                    </a>
                    <a href="{{ route('cron.index') }}" class="{{ request()->routeIs('cron.*') ? 'active' : '' }}">
                        <x-icon name="clock" /> Cron jobs
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('ftp.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="folder" /> FTP</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('ftp.index') }}" class="{{ request()->routeIs('ftp.index') ? 'active' : '' }}">
                        <x-icon name="folder" /> Manage FTP
                    </a>
                    <a href="{{ route('ftp.add') }}" class="{{ request()->routeIs('ftp.add') ? 'active' : '' }}">
                        <x-icon name="users" /> Add FTP Account
                    </a>
                    <a href="{{ route('ftp.connections') }}" class="{{ request()->routeIs('ftp.connections') ? 'active' : '' }}">
                        <x-icon name="server" /> FTP Connections
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('databases.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="database" /> Database</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    @if ($phpmyadminInstalled)
                        <a href="{{ \App\Services\PanelPorts::userBase(request()) }}/phpmyadmin-signon" target="_blank" rel="noopener" title="Open phpMyAdmin in a new tab">
                            <x-icon name="database" /> phpMyAdmin &#8599;
                        </a>
                    @endif
                    <a href="{{ route('databases.index') }}" class="{{ request()->routeIs('databases.index') ? 'active' : '' }}">
                        <x-icon name="database" /> Databases
                    </a>
                    <a href="{{ route('databases.wizard') }}" class="{{ request()->routeIs('databases.wizard*') ? 'active' : '' }}">
                        <x-icon name="database" /> Database Wizard
                    </a>
                    <a href="{{ route('databases.remote') }}" class="{{ request()->routeIs('databases.remote*') ? 'active' : '' }}">
                        <x-icon name="server" /> Remote Database
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('domains.*', 'subdomains.*', 'aliases.*', 'parked.*', 'redirects.*', 'dns.*', 'network-tools.*', 'dnssec.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="globe" /> Domains</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('domains.index') }}" class="{{ request()->routeIs('domains.index') ? 'active' : '' }}">
                        <x-icon name="globe" /> Manage Domains
                    </a>
                    <a href="{{ route('domains.add') }}" class="{{ request()->routeIs('domains.add') ? 'active' : '' }}">
                        <x-icon name="globe" /> Add Domain
                    </a>
                    <a href="{{ route('domains.addon') }}" class="{{ request()->routeIs('domains.addon') ? 'active' : '' }}">
                        <x-icon name="globe" /> Add Addon Domain
                    </a>
                    <a href="{{ route('subdomains.index') }}" class="{{ request()->routeIs('subdomains.*') ? 'active' : '' }}">
                        <x-icon name="globe" /> Subdomains
                    </a>
                    <a href="{{ route('aliases.index') }}" class="{{ request()->routeIs('aliases.*') ? 'active' : '' }}">
                        <x-icon name="globe" /> Aliases
                    </a>
                    <a href="{{ route('redirects.index') }}" class="{{ request()->routeIs('redirects.*') ? 'active' : '' }}">
                        <x-icon name="globe" /> Redirects
                    </a>
                    <a href="{{ route('dns.index') }}" class="{{ request()->routeIs('dns.*') ? 'active' : '' }}">
                        <x-icon name="server" /> DNS Zone Settings
                    </a>
                    <a href="{{ route('network-tools.index') }}" class="{{ request()->routeIs('network-tools.*') ? 'active' : '' }}">
                        <x-icon name="server" /> Network Tools
                    </a>
                    <a href="{{ route('dnssec.index') }}" class="{{ request()->routeIs('dnssec.*') ? 'active' : '' }}">
                        <x-icon name="shield" /> Manage DNSSEC
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('websites.*', 'ssl.*', 'wordpress.*', 'php-selector.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="document" /> Websites</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('websites.index') }}" class="{{ request()->routeIs('websites.*') ? 'active' : '' }}">
                        <x-icon name="globe" /> Websites and HTTPS
                    </a>
                    <a href="{{ route('ssl.index') }}" class="{{ request()->routeIs('ssl.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> SSL / HTTPS
                    </a>
                    <a href="{{ route('git.index') }}" class="{{ request()->routeIs('git.*') ? 'active' : '' }}">
                        <x-icon name="server" /> Git deployment
                    </a>
                    <a href="{{ route('wordpress.index') }}" class="{{ request()->routeIs('wordpress.*') ? 'active' : '' }}">
                        <x-icon name="document" /> WordPress
                    </a>
                    <a href="{{ route('php-selector.index') }}" class="{{ request()->routeIs('php-selector.*') ? 'active' : '' }}">
                        <x-icon name="document" /> PHP selector
                    </a>
                </div>
            </details>

            <details class="nav-group{{ request()->routeIs('services.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="chart" /> Metrics</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
                    <a href="{{ route('services.index') }}" class="{{ request()->routeIs('services.*') ? 'active' : '' }}">
                        <x-icon name="server" /> Services
                    </a>
                </div>
            </details>

            @if (auth()->user()->isReseller())
                <details class="nav-group{{ request()->routeIs('reseller.*') ? ' is-active' : '' }}" open>
                    <summary class="nav-label">
                        <span class="nav-title"><x-icon name="users" /> Reseller</span>
                        <x-icon name="chevron" class="nav-chevron" />
                    </summary>
                    <div class="nav-sub">
                        <a href="{{ route('reseller.index') }}" class="{{ request()->routeIs('reseller.*') ? 'active' : '' }}">
                            <x-icon name="users" /> Reseller accounts
                        </a>
                    </div>
                </details>
            @endif

            <details class="nav-group{{ request()->routeIs('account.*', 'api-tokens.*', 'security.*', 'license.*') ? ' is-active' : '' }}" open>
                <summary class="nav-label">
                    <span class="nav-title"><x-icon name="users" /> Account</span>
                    <x-icon name="chevron" class="nav-chevron" />
                </summary>
                <div class="nav-sub">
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
                    <a href="{{ route('license.show') }}" class="{{ request()->routeIs('license.*') ? 'active' : '' }}">
                        <x-icon name="lock" /> License
                    </a>
                </div>
            </details>

            @if (auth()->user()->isAdmin())
                <details class="nav-group" open>
                    <summary class="nav-label">
                        <span class="nav-title"><x-icon name="lock" /> Administration</span>
                        <x-icon name="chevron" class="nav-chevron" />
                    </summary>
                    <div class="nav-sub">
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
                    </div>
                </details>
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
            <button type="button" class="menu-btn" id="menuButton" aria-label="Open menu" aria-controls="sidebar" aria-expanded="false">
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

        @if ($impersonating)
            <div class="flash err" style="display:flex;align-items:center;justify-content:space-between;gap:12px;flex-wrap:wrap">
                <span>
                    You are signed in as <strong>{{ auth()->user()->loginName() }}</strong>.
                    The admin <strong>{{ $impersonating->loginName() }}</strong> started this session.
                </span>
                <form method="POST" action="{{ route('impersonate.leave') }}" class="inline">
                    @csrf
                    <button type="submit" class="btn small">Leave and return to admin</button>
                </form>
            </div>
        @endif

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
    </div>
</div>

<script>
    document.documentElement.classList.add('js');

    (function () {
        var sidebar = document.getElementById('sidebar');
        var overlay = document.getElementById('overlay');
        var button = document.getElementById('menuButton');
        var closeButton = document.getElementById('sideClose');
        var mobile = window.matchMedia('(max-width: 900px)');
        var groups = sidebar ? sidebar.querySelectorAll('.nav-group') : [];

        function syncGroups() {
            groups.forEach(function (group) {
                group.open = !mobile.matches || group.classList.contains('is-active');
            });

            if (!mobile.matches && sidebar.classList.contains('open')) {
                setOpen(false);
            }
        }

        function setOpen(open) {
            if (!sidebar || !overlay) {
                return;
            }

            sidebar.classList.toggle('open', open);
            overlay.hidden = !open;
            document.body.classList.toggle('nav-open', open);

            if (button) {
                button.setAttribute('aria-expanded', open ? 'true' : 'false');
            }
        }

        if (sidebar) {
            syncGroups();

            if (mobile.addEventListener) {
                mobile.addEventListener('change', syncGroups);
            } else if (mobile.addListener) {
                mobile.addListener(syncGroups);
            }

            if (button) {
                button.addEventListener('click', function () {
                    setOpen(!sidebar.classList.contains('open'));
                });
            }

            if (closeButton) {
                closeButton.addEventListener('click', function () {
                    setOpen(false);
                });
            }

            if (overlay) {
                overlay.addEventListener('click', function () {
                    setOpen(false);
                });
            }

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
