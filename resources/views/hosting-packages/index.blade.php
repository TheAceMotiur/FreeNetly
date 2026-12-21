@extends('layouts.whm')

@section('title', 'Hosting packages')

@section('content')
    @php($default = $packages->firstWhere('is_default', true))

    <div class="panel">
        <h2>Default package</h2>

        @if ($default)
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                New accounts use this package unless you choose another one.
            </p>
            <table>
                <tbody>
                <tr>
                    <td>Disk space</td>
                    <td>{{ number_format($default->disk_mb / 1024, 2) }} GB</td>
                    <td>Bandwidth</td>
                    <td>{{ number_format($default->bandwidth_mb / 1024, 0) }} GB per month</td>
                </tr>
                <tr>
                    <td>FTP accounts</td>
                    <td>{{ $default->ftp_accounts }}</td>
                    <td>MySQL databases</td>
                    <td>{{ $default->mysql_databases }}</td>
                </tr>
                <tr>
                    <td>Addon domains</td>
                    <td>{{ $default->addon_domains }}</td>
                    <td>Parked domains</td>
                    <td>{{ $default->parked_domains }}</td>
                </tr>
                <tr>
                    <td>Mailboxes</td>
                    <td>{{ $default->mailboxes }}</td>
                    <td>Mail aliases</td>
                    <td>{{ $default->mail_aliases }}</td>
                </tr>
                <tr>
                    <td>Site backups</td>
                    <td colspan="3">{{ $default->backups }} per account</td>
                </tr>
                </tbody>
            </table>
        @else
            <p class="muted" style="font-size:13px">No package is the default yet.</p>
        @endif
    </div>

    <div class="panel">
        <h2>Add a package</h2>
        <form method="POST" action="{{ route('hosting-packages.store') }}">
            @csrf
            <div class="field">
                <label>
                    Name
                    <input type="text" name="name" value="{{ old('name') }}" required maxlength="60">
                </label>
                <label style="max-width:130px">
                    Disk (MB)
                    <input type="number" name="disk_mb" value="{{ old('disk_mb', 1024) }}" min="100" required>
                </label>
                <label style="max-width:150px">
                    Bandwidth (MB)
                    <input type="number" name="bandwidth_mb" value="{{ old('bandwidth_mb', 51200) }}" min="1024" required>
                </label>
                <label style="max-width:110px">
                    FTP
                    <input type="number" name="ftp_accounts" value="{{ old('ftp_accounts', 3) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    MySQL
                    <input type="number" name="mysql_databases" value="{{ old('mysql_databases', 5) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    Addon
                    <input type="number" name="addon_domains" value="{{ old('addon_domains', 5) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    Parked
                    <input type="number" name="parked_domains" value="{{ old('parked_domains', 6) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    Mailboxes
                    <input type="number" name="mailboxes" value="{{ old('mailboxes', 10) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    Aliases
                    <input type="number" name="mail_aliases" value="{{ old('mail_aliases', 10) }}" min="0" required>
                </label>
                <label style="max-width:110px">
                    Backups
                    <input type="number" name="backups" value="{{ old('backups', 10) }}" min="0" required>
                </label>
                <label style="max-width:none;display:flex;align-items:center;gap:6px;font-size:13px">
                    <input type="checkbox" name="is_default" value="1" style="width:auto;margin:0">
                    Make this the default
                </label>
                <label style="max-width:none;display:flex;align-items:center;gap:6px;font-size:13px">
                    <input type="checkbox" name="reseller_allowed" value="1" checked style="width:auto;margin:0">
                    Open to resellers
                </label>
                <button type="submit" class="btn">Add package</button>
            </div>
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                Disk and bandwidth are in MB. 1024 MB is 1 GB. Addon domains do
                not count the primary domain of the account.
            </p>
        </form>
    </div>

    <div class="panel">
        <h2>Packages</h2>
        <table class="hosting-package-table">
            <thead>
            <tr>
                <th>Name</th>
                <th>Disk</th>
                <th>Bandwidth</th>
                <th>FTP</th>
                <th>MySQL</th>
                <th>Addon</th>
                <th>Parked</th>
                <th>Mail</th>
                <th>Backups</th>
                <th>Resellers</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($packages as $package)
                <tr>
                    <td data-label="Name">
                        {{ $package->name }}
                        @if ($package->is_default)
                            <span class="badge ok">default</span>
                        @endif
                    </td>
                    <td data-label="Disk">{{ number_format($package->disk_mb / 1024, 2) }} GB</td>
                    <td data-label="Bandwidth">{{ number_format($package->bandwidth_mb / 1024, 0) }} GB</td>
                    <td data-label="FTP">{{ $package->ftp_accounts }}</td>
                    <td data-label="MySQL">{{ $package->mysql_databases }}</td>
                    <td data-label="Addon">{{ $package->addon_domains }}</td>
                    <td data-label="Parked">{{ $package->parked_domains }}</td>
                    <td data-label="Mail">{{ $package->mailboxes }} / {{ $package->mail_aliases }}</td>
                    <td data-label="Backups">{{ $package->backups }}</td>
                    <td data-label="Resellers">
                        @if ($package->reseller_allowed)
                            <span class="badge ok">yes</span>
                        @else
                            <span class="badge off">no</span>
                        @endif
                    </td>
                    <td class="hosting-package-actions">
                        <div class="row-actions">
                            <details class="more">
                                <summary class="btn ghost small">Edit</summary>
                                <div class="more-box">
                                    <form method="POST" action="{{ route('hosting-packages.update', $package) }}">
                                        @csrf
                                        <label>
                                            Name
                                            <input type="text" name="name" value="{{ $package->name }}" required maxlength="60">
                                        </label>
                                        <label>
                                            Disk (MB)
                                            <input type="number" name="disk_mb" value="{{ $package->disk_mb }}" min="100" required>
                                        </label>
                                        <label>
                                            Bandwidth (MB)
                                            <input type="number" name="bandwidth_mb" value="{{ $package->bandwidth_mb }}" min="1024" required>
                                        </label>
                                        <label>
                                            FTP accounts
                                            <input type="number" name="ftp_accounts" value="{{ $package->ftp_accounts }}" min="0" required>
                                        </label>
                                        <label>
                                            MySQL databases
                                            <input type="number" name="mysql_databases" value="{{ $package->mysql_databases }}" min="0" required>
                                        </label>
                                        <label>
                                            Addon domains
                                            <input type="number" name="addon_domains" value="{{ $package->addon_domains }}" min="0" required>
                                        </label>
                                        <label>
                                            Parked domains
                                            <input type="number" name="parked_domains" value="{{ $package->parked_domains }}" min="0" required>
                                        </label>
                                        <label>
                                            Mailboxes
                                            <input type="number" name="mailboxes" value="{{ $package->mailboxes }}" min="0" required>
                                        </label>
                                        <label>
                                            Mail aliases
                                            <input type="number" name="mail_aliases" value="{{ $package->mail_aliases }}" min="0" required>
                                        </label>
                                        <label>
                                            Site backups
                                            <input type="number" name="backups" value="{{ $package->backups }}" min="0" required>
                                        </label>
                                        <label style="flex-direction:row;align-items:center;gap:6px;font-size:13px">
                                            <input type="checkbox" name="is_default" value="1" @checked($package->is_default) style="width:auto;margin:0">
                                            Default package
                                        </label>
                                        <label style="flex-direction:row;align-items:center;gap:6px;font-size:13px">
                                            <input type="checkbox" name="reseller_allowed" value="1" @checked($package->reseller_allowed) style="width:auto;margin:0">
                                            Open to resellers
                                        </label>
                                        <button type="submit" class="btn small">Save package</button>
                                    </form>
                                </div>
                            </details>

                            @unless ($package->is_default)
                                <form method="POST" action="{{ route('hosting-packages.default', $package) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Make default</button>
                                </form>
                            @endunless

                            <form method="POST" action="{{ route('hosting-packages.destroy', $package) }}" class="inline"
                                  onsubmit="return confirm('Delete the package {{ $package->name }}? A package that an account uses cannot be deleted.');">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn danger small">Delete</button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="muted hosting-package-empty">No package exists. Add one above.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
