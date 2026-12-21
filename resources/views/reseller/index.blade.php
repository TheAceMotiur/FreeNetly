@extends('layouts.app')

@section('title', 'Reseller')

@section('content')
    @if (session('account_login'))
        @php($login = session('account_login'))
        <div class="panel">
            <h2>Account is ready</h2>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                These details are also sent to the owner by e-mail when mail is set up.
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
                <tr>
                    <td>User panel</td>
                    <td colspan="3">{{ \App\Services\PanelPorts::userBase(request()) }}</td>
                </tr>
                </tbody>
            </table>
        </div>
    @endif

    @if (session('problems'))
        <div class="panel">
            <h2>Items that need a check</h2>
            @foreach (session('problems') as $problem)
                <div class="flash err" style="margin-bottom:6px">{{ $problem }}</div>
            @endforeach
        </div>
    @endif

    <div class="cards">
        <div class="card">
            <div class="label">Accounts</div>
            <div class="value">{{ $subAccounts->count() }} / {{ $reseller->reseller_max_accounts }}</div>
            <div class="sub">{{ $remaining['accounts'] }} slots left</div>
        </div>
        <div class="card">
            <div class="label">Disk budget</div>
            <div class="value">
                {{ number_format($reseller->resellerDiskUsedMb() / 1024, 1) }} GB
            </div>
            <div class="sub">
                of {{ number_format($reseller->reseller_disk_mb / 1024, 0) }} GB used ·
                {{ number_format($remaining['disk_mb'] / 1024, 1) }} GB left
            </div>
        </div>
        <div class="card">
            <div class="label">Bandwidth budget</div>
            <div class="value">
                {{ number_format($reseller->resellerBandwidthUsedMb() / 1024, 0) }} GB
            </div>
            <div class="sub">
                of {{ number_format($reseller->reseller_bandwidth_mb / 1024, 0) }} GB used ·
                {{ number_format($remaining['bandwidth_mb'] / 1024, 0) }} GB left
            </div>
        </div>
    </div>

    <div class="panel">
        <h2>Your reseller features and limits</h2>
        <ul class="muted" style="font-size:13px;line-height:1.7;margin:0;padding-left:20px">
            <li>You can create accounts with packages that the server admin opened to resellers.</li>
            <li>Your account slots, disk budget and bandwidth budget limit every new account and package change.</li>
            <li>You can suspend, resume, reset the password of, move and remove the accounts you created.</li>
            <li>Each account has its own package limits for websites, databases, mail, FTP and parked domains.</li>
            <li>You cannot open WHM, change server services, or make another reseller. Only the server admin can change your limits.</li>
            <li>A removed account keeps its files on disk.</li>
        </ul>
    </div>

    <div class="panel">
        <h2>Create an account</h2>

        @if ($packages->isEmpty())
            <p class="muted" style="font-size:14px;margin:0">
                No package is open to resellers yet. Ask the server admin to open a package.
            </p>
        @else
            @if ($remaining['accounts'] === 0)
                <div class="notice">
                    All your account slots are in use. Ask the server admin for a higher limit,
                    or remove an account first.
                </div>
            @endif

            <form method="POST" action="{{ route('reseller.accounts.store') }}">
                @csrf
                <div class="field">
                    <label>
                        Domain
                        <input type="text" name="domain" value="{{ old('domain') }}" placeholder="example.com" required>
                    </label>
                    <label>
                        Username (optional)
                        <input type="text" name="username" value="{{ old('username') }}" maxlength="32"
                               placeholder="auto from email">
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
                    <label style="max-width:220px">
                        Package
                        <select name="package_id" required>
                            @foreach ($packages as $package)
                                <option value="{{ $package->id }}" @selected(old('package_id') == $package->id)>
                                    {{ $package->name }} ({{ number_format($package->disk_mb / 1024, 1) }} GB)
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
                    The account gets its own website, Linux user and login. It uses the user
                    panel only. The package of the account uses your disk and bandwidth budget.
                    With the ticked box the panel asks Let's Encrypt for the new site at once.
                </p>
            </form>
        @endif
    </div>

    <div class="panel">
        <h2>Packages open to you</h2>
        <table class="reseller-package-table">
            <thead>
            <tr>
                <th>Package</th>
                <th>Disk</th>
                <th>Bandwidth</th>
                <th>Websites</th>
                <th>Databases</th>
                <th>Mailboxes</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($packages as $package)
                <tr>
                    <td data-label="Package">{{ $package->name }}</td>
                    <td class="muted" data-label="Disk">{{ number_format($package->disk_mb / 1024, 1) }} GB</td>
                    <td class="muted" data-label="Bandwidth">{{ number_format($package->bandwidth_mb / 1024, 0) }} GB</td>
                    <td class="muted" data-label="Websites">{{ $package->maxWebsites() }}</td>
                    <td class="muted" data-label="Databases">{{ $package->mysql_databases }}</td>
                    <td class="muted" data-label="Mailboxes">{{ $package->mailboxes }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted reseller-empty">No package is open to resellers yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Your accounts</h2>
        @if ($subAccounts->isNotEmpty())
            <form id="reseller-bulk" method="POST" action="{{ route('reseller.accounts.bulk') }}" class="field"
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
        @endif
        <table class="reseller-account-table">
            <thead>
            <tr>
                <th></th>
                <th>Domain</th>
                <th>Login</th>
                <th>Package</th>
                <th>Use</th>
                <th>Status</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($subAccounts as $account)
                <tr>
                    <td data-label="Select">
                        <input type="checkbox" form="reseller-bulk" name="ids[]" value="{{ $account->id }}"
                               aria-label="Select {{ $account->domain }}">
                    </td>
                    <td data-label="Domain">{{ $account->domain }}</td>
                    <td class="muted" data-label="Login">
                        {{ $account->username ?: $account->email }}
                        @if ($account->username)
                            <div style="font-size:12px">{{ $account->email }}</div>
                        @endif
                    </td>
                    <td data-label="Package">{{ $account->package?->name ?? '—' }}</td>
                    <td class="muted" style="font-size:12px;line-height:1.6" data-label="Use">
                        {{ $account->websites_count }} website(s)<br>
                        {{ $account->mailboxes_count }} mailbox(es) ·
                        {{ $account->databases_count }} database(s)
                    </td>
                    <td data-label="Status">
                        @if ($account->isSuspended())
                            <span class="badge off">suspended</span>
                        @else
                            <span class="badge ok">active</span>
                        @endif
                    </td>
                    <td class="reseller-actions">
                        <details class="more">
                            <summary class="btn ghost small">Manage</summary>
                            <div class="more-box">
                                @if ($account->isSuspended())
                                    <form method="POST" action="{{ route('reseller.accounts.resume', $account) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="btn small">Resume</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('reseller.accounts.suspend', $account) }}" class="inline"
                                          onsubmit="return confirm('Suspend {{ $account->domain }}? Its sites go offline.');">
                                        @csrf
                                        <button type="submit" class="btn danger small">Suspend</button>
                                    </form>
                                @endif

                                <form method="POST" action="{{ route('reseller.accounts.reset-link', $account) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Reset link</button>
                                </form>

                                <form method="POST" action="{{ route('reseller.accounts.password', $account) }}" class="inline">
                                    @csrf
                                    <input type="password" name="password" placeholder="new password (12+)" minlength="12" required
                                           aria-label="New password for {{ $account->email }}">
                                    <button type="submit" class="btn ghost small">Set password</button>
                                </form>

                                <form method="POST" action="{{ route('reseller.accounts.package', $account) }}" class="inline">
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

                                <form method="POST" action="{{ route('reseller.accounts.destroy', $account) }}" class="inline"
                                      onsubmit="return confirm(this.elements.delete_files.checked ? 'Remove the account {{ $account->domain }} and its sites, databases, FTP logins and cron jobs? Its site files are deleted permanently.' : 'Remove the account {{ $account->domain }} and its sites, databases, FTP logins and cron jobs? Its site files are archived.');">
                                    @csrf
                                    @method('DELETE')
                                    <label style="font-size:12px;display:inline-flex;align-items:center;gap:4px;white-space:nowrap">
                                        <input type="checkbox" name="delete_files" value="1" style="width:auto;margin:0">
                                        Delete files permanently
                                    </label>
                                    <button type="submit" class="btn danger small">Remove account</button>
                                </form>
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="muted reseller-empty">You made no account yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
