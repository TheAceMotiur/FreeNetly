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
                <label style="max-width:none;display:flex;align-items:center;gap:6px;font-size:13px">
                    <input type="checkbox" name="is_default" value="1" style="width:auto;margin:0">
                    Make this the default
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
        <table>
            <thead>
            <tr>
                <th>Name</th>
                <th>Disk</th>
                <th>Bandwidth</th>
                <th>FTP</th>
                <th>MySQL</th>
                <th>Addon</th>
                <th>Parked</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($packages as $package)
                <tr>
                    <td>
                        {{ $package->name }}
                        @if ($package->is_default)
                            <span class="badge ok">default</span>
                        @endif
                    </td>
                    <td>{{ number_format($package->disk_mb / 1024, 2) }} GB</td>
                    <td>{{ number_format($package->bandwidth_mb / 1024, 0) }} GB</td>
                    <td>{{ $package->ftp_accounts }}</td>
                    <td>{{ $package->mysql_databases }}</td>
                    <td>{{ $package->addon_domains }}</td>
                    <td>{{ $package->parked_domains }}</td>
                    <td>
                        <div class="row-actions">
                            @unless ($package->is_default)
                                <form method="POST" action="{{ route('hosting-packages.default', $package) }}" class="inline">
                                    @csrf
                                    <button type="submit" class="btn ghost small">Make default</button>
                                </form>
                            @endunless
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="muted">No package exists. Add one above.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
