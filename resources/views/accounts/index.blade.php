@extends('layouts.whm')

@section('title', 'Accounts')

@section('content')
    @if (session('account_login'))
        @php($login = session('account_login'))
        <div class="panel">
            <h2>Account is ready</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Log in to the user panel with these details.
            </p>
            <table>
                <tbody>
                <tr>
                    <td>Domain</td>
                    <td>{{ $login['domain'] }}</td>
                    <td>Username</td>
                    <td>{{ $login['username'] ?? '—' }}</td>
                </tr>
                <tr>
                    <td>Email</td>
                    <td>{{ $login['email'] }}</td>
                    <td>Password</td>
                    <td><code>{{ $login['password'] }}</code></td>
                </tr>
                </tbody>
            </table>
        </div>
    @endif

    <div class="panel">
        <h2>Create an account</h2>
        <form method="POST" action="{{ route('accounts.store') }}">
            @csrf
            <div class="field">
                <label>
                    Domain
                    <input type="text" name="domain" value="{{ old('domain') }}" placeholder="example.com" required>
                </label>
                <label>
                    Username
                    <input type="text" name="username" value="{{ old('username') }}" required maxlength="32"
                           placeholder="letters, numbers, - or _">
                </label>
                <label>
                    Account name
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="100">
                </label>
                <label>
                    Email
                    <input type="email" name="email" value="{{ old('email') }}" required>
                </label>
                <label>
                    Password
                    <input type="password" name="password" required minlength="12" autocomplete="new-password"
                           placeholder="12 characters, letters and numbers">
                </label>
                <label style="max-width:190px">
                    Package
                    <select name="package_id" required>
                        @foreach ($packages as $package)
                            <option value="{{ $package->id }}"
                                @selected(old('package_id', $defaultPackage?->id) == $package->id)>
                                {{ $package->name }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label style="display:inline-flex;align-items:center;gap:6px;font-size:13px;font-weight:500;padding-bottom:8px">
                    <input type="checkbox" name="https" value="1" style="width:auto" @checked(old('https', '1'))>
                    Try HTTPS now
                </label>
                <button type="submit" class="btn">Create account</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                This creates the website, the Linux user and the login. The account
                uses the user panel only. It cannot open this admin panel. With the
                ticked box the panel asks Let's Encrypt for the new site at once.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Disk quota</h2>

        @if (! $quota['tools'])
            <p class="muted" style="font-size:14px;margin:0">
                The quota tools are not installed. Run <code>install.sh</code> again to install them.
            </p>
        @elseif (! $quota['mounted'])
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                The disk quota is off, so a site can use the whole disk. Turn it on to stop each
                site at the disk limit of its package. The helper adds the mount option to
                <code>/etc/fstab</code> and remounts the disk. If the remount fails, a server
                restart is needed and the panel says so.
            </p>
            <form method="POST" action="{{ route('admin.quota.enable') }}" class="inline"
                  onsubmit="return confirm('Turn the disk quota on? The helper changes /etc/fstab and remounts the disk.');">
                @csrf
                <button type="submit" class="btn">Turn the disk quota on</button>
            </form>
        @else
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                The disk quota is on ({{ $quota['fstype'] }}). Each site stops at the disk limit
                of the package of its owner. The limit is applied every hour and on the button below.
            </p>
            <form method="POST" action="{{ route('admin.quota.apply') }}" class="inline"
                  onsubmit="return confirm('Apply the package disk limit to every site now?');">
                @csrf
                <button type="submit" class="btn">Apply the limits now</button>
            </form>
        @endif
    </div>

    @if (session('problems'))
        <div class="panel">
            <h2>Items that need a check</h2>
            @foreach (session('problems') as $problem)
                <div class="flash err" style="margin-bottom:6px">{{ $problem }}</div>
            @endforeach
        </div>
    @endif

    <div class="panel">
        <h2>Accounts</h2>

        <form method="GET" action="{{ route('accounts.index') }}" class="field" style="margin-bottom:12px">
            <label style="max-width:300px">
                Search
                <input type="search" name="q" value="{{ $search }}" placeholder="domain, name or email">
            </label>
            <label style="max-width:260px">
                Show
                <select name="reseller">
                    <option value="">All accounts</option>
                    <option value="none" @selected($resellerFilter === 'none')>No reseller</option>
                    @foreach ($resellers as $reseller)
                        <option value="{{ $reseller->id }}" @selected($resellerFilter === (string) $reseller->id)>
                            Accounts of {{ $reseller->domain }}
                        </option>
                    @endforeach
                </select>
            </label>
            <button type="submit" class="btn">Filter</button>
            <a class="btn ghost small" href="{{ route('accounts.index') }}">Clear</a>
        </form>

        <form id="account-bulk" method="POST" action="{{ route('accounts.bulk') }}" class="field"
              onsubmit="return confirm(this.elements.action.value === 'terminate' ? (this.elements.delete_files.checked ? 'Remove the selected accounts and delete their site files permanently?' : 'Remove the selected accounts? Their site files are archived.') : 'Apply this action to the selected accounts?');">
            @csrf
            <label style="max-width:240px">
                Bulk action
                <select name="action">
                    <option value="suspend">Suspend selected</option>
                    <option value="resume">Resume selected</option>
                    <option value="terminate">Remove selected</option>
                </select>
            </label>
            <label style="font-size:12px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap">
                <input type="checkbox" name="delete_files" value="1" style="width:auto;margin:0">
                Delete site files
            </label>
            <button type="submit" class="btn small">Apply to selected</button>
        </form>

        <table class="account-table">
            <thead>
            <tr>
                <th></th>
                <th>Domain</th>
                <th>Login</th>
                <th>Package</th>
                <th>Reseller</th>
                <th>Use</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($accounts as $account)
                <tr>
                    <td data-label="Select">
                        <input type="checkbox" form="account-bulk" name="ids[]" value="{{ $account->id }}"
                               aria-label="Select {{ $account->domain }}">
                    </td>
                    <td data-label="Domain">
                        {{ $account->domain }}
                        @if ($account->is_reseller)
                            <span class="badge ok">reseller</span>
                        @endif
                        @if ($account->isSuspended())
                            <span class="badge off">suspended</span>
                        @endif
                    </td>
                    <td class="muted" data-label="Login">
                        {{ $account->username ?: $account->email }}
                        @if ($account->username)
                            <div style="font-size:12px">{{ $account->email }}</div>
                        @endif
                    </td>
                    <td data-label="Package">{{ $account->package?->name ?? '—' }}</td>
                    <td class="muted" data-label="Reseller">{{ $account->reseller?->domain ?? '—' }}</td>
                    <td class="muted" style="font-size:12px;line-height:1.6" data-label="Use">
                        {{ max(0, $account->websites_count - 1) }}/{{ $account->package?->addon_domains ?? '—' }} addon<br>
                        {{ $account->databases_count }}/{{ $account->package?->mysql_databases ?? '—' }} MySQL<br>
                        {{ $account->ftp_accounts_count }}/{{ $account->package?->ftp_accounts ?? '—' }} FTP ·
                        {{ $account->parked_domains_count }}/{{ $account->package?->parked_domains ?? '—' }} parked
                    </td>
                    <td class="account-actions">
                        @php($mainSite = $account->websites->firstWhere('domain', $account->domain))
                        @if ($mainSite)
                            @if ($mainSite->https)
                                <span class="badge ok">HTTPS on</span>
                            @else
                                <form method="POST" action="{{ route('admin.ssl.websites.secure', $mainSite) }}" class="inline"
                                      onsubmit="return confirm('Request a Let\'s Encrypt certificate for {{ $account->domain }}? The domain must point to this server.');">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Enable HTTPS</button>
                                </form>
                            @endif
                        @endif
                        <a class="btn ghost small" href="{{ route('admin.ssl.index') }}">SSL / HTTPS</a>
                        <details class="more">
                            <summary class="btn ghost small">Manage</summary>
                            <div class="more-box">
                                @if ($account->isSuspended())
                                    <form method="POST" action="{{ route('accounts.resume', $account) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn small">Resume</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('accounts.suspend', $account) }}" class="inline"
                                          onsubmit="return confirm('Suspend {{ $account->domain }}? Its sites go offline.');">
                                        @csrf
                                        <button type="submit" class="btn danger small">Suspend</button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('accounts.reset-link', $account) }}" class="inline">
                            @csrf
                            <button type="submit" class="btn ghost small">Reset link</button>
                        </form>

                        @unless ($account->isSuspended())
                            <form method="POST" action="{{ route('accounts.impersonate', $account) }}" class="inline"
                                  onsubmit="return confirm('Sign in as {{ $account->domain }}? You can return to the admin panel with the Leave button.');">
                                @csrf
                                <button type="submit" class="btn ghost small">Sign in as account</button>
                            </form>
                        @endunless

                        <form method="POST" action="{{ route('accounts.password', $account) }}" class="inline">
                                    @csrf
                                    <input type="password" name="password" placeholder="new password (12+)" minlength="12" required
                                           aria-label="New password for {{ $account->email }}">
                                    <button type="submit" class="btn ghost small">Set password</button>
                                </form>

                                <form method="POST" action="{{ route('accounts.password-email', $account) }}" class="inline"
                                      onsubmit="return confirm('Set a new password for {{ $account->email }} and send it by e-mail?');">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Reset and email password</button>
                                </form>

                                <form method="POST" action="{{ route('accounts.package', $account) }}" class="inline">
                                    @csrf
                                    <select name="package_id" aria-label="Package for {{ $account->domain }}">
                                        @foreach ($packages as $package)
                                            <option value="{{ $package->id }}" @selected($account->package_id === $package->id)>
                                                {{ $package->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                    <button type="submit" class="btn ghost small">Change package</button>
                                </form>

                                <form method="POST" action="{{ route('accounts.terminate', $account) }}" class="inline"
                                      onsubmit="return confirm(this.elements.delete_files.checked ? 'Remove the account {{ $account->domain }} and its sites, databases, FTP logins and cron jobs? Its site files are deleted permanently.' : 'Remove the account {{ $account->domain }} and its sites, databases, FTP logins and cron jobs? Its site files are archived.');">
                                    @csrf
                                    <label style="font-size:12px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap">
                                        <input type="checkbox" name="delete_files" value="1" style="width:auto;margin:0">
                                        Delete files permanently
                                    </label>
                                    <button type="submit" class="btn danger small">Remove account</button>
                                </form>

                                @if ($account->is_reseller && $account->sub_accounts_count > 0)
                                    <form method="POST" action="{{ route('accounts.terminate', $account) }}" class="inline"
                                          onsubmit="return confirm(this.elements.delete_files.checked ? 'Remove the reseller {{ $account->domain }} and its {{ $account->sub_accounts_count }} accounts? Their site files are deleted permanently.' : 'Remove the reseller {{ $account->domain }} and its {{ $account->sub_accounts_count }} accounts? Their site files are archived.');">
                                        @csrf
                                        <input type="hidden" name="with_accounts" value="1">
                                        <label style="font-size:12px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap">
                                            <input type="checkbox" name="delete_files" value="1" style="width:auto;margin:0">
                                            Delete files of all removed accounts
                                        </label>
                                        <button type="submit" class="btn danger small">Remove account and its accounts</button>
                                    </form>
                                @endif
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted account-empty">No account exists yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($accounts->hasPages())
            <div class="pager">
                <div>
                    @if ($accounts->previousPageUrl())
                        <a class="btn ghost small" href="{{ $accounts->previousPageUrl() }}">Previous</a>
                    @endif
                </div>
                <div class="muted" style="font-size:13px">
                    Page {{ $accounts->currentPage() }} of {{ $accounts->lastPage() }}
                    · {{ $accounts->total() }} accounts
                </div>
                <div>
                    @if ($accounts->nextPageUrl())
                        <a class="btn ghost small" href="{{ $accounts->nextPageUrl() }}">Next</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
