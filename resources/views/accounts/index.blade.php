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
                    <td>Email</td>
                    <td>{{ $login['email'] }}</td>
                </tr>
                <tr>
                    <td>Password</td>
                    <td><code>{{ $login['password'] }}</code></td>
                    <td>User panel</td>
                    <td>{{ \App\Services\PanelPorts::userBase(request()) }}</td>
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
                    Account name
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="100">
                </label>
                <label>
                    Email
                    <input type="email" name="email" value="{{ old('email') }}" required>
                </label>
                <label>
                    Password
                    <input type="password" name="password" required minlength="8" autocomplete="new-password">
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
                <button type="submit" class="btn">Create account</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                This creates the website, the Linux user and the login. The account
                uses the user panel only. It cannot open this admin panel.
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
        <table>
            <thead>
            <tr>
                <th>Domain</th>
                <th>Login</th>
                <th>Package</th>
                <th>Use</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($accounts as $account)
                <tr>
                    <td>
                        {{ $account->domain }}
                        @if ($account->isSuspended())
                            <span class="badge off">suspended</span>
                        @endif
                    </td>
                    <td class="muted">{{ $account->email }}</td>
                    <td>{{ $account->package?->name ?? '—' }}</td>
                    <td class="muted" style="font-size:12px;line-height:1.6">
                        {{ max(0, $account->websites_count - 1) }}/{{ $account->package?->addon_domains ?? '—' }} addon<br>
                        {{ $account->databases_count }}/{{ $account->package?->mysql_databases ?? '—' }} MySQL<br>
                        {{ $account->ftp_accounts_count }}/{{ $account->package?->ftp_accounts ?? '—' }} FTP ·
                        {{ $account->parked_domains_count }}/{{ $account->package?->parked_domains ?? '—' }} parked
                    </td>
                    <td>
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

                        <form method="POST" action="{{ route('accounts.password', $account) }}" class="inline">
                                    @csrf
                                    <input type="password" name="password" placeholder="new password" minlength="8" required
                                           aria-label="New password for {{ $account->email }}">
                                    <button type="submit" class="btn ghost small">Set password</button>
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
                                      onsubmit="return confirm('Remove the account {{ $account->domain }} and its sites, databases, FTP logins and cron jobs? Files stay on disk.');">
                                    @csrf
                                    <button type="submit" class="btn danger small">Remove account</button>
                                </form>
                            </div>
                        </details>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted">No account exists yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
