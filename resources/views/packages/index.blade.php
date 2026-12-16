@extends('layouts.whm')

@section('title', 'System packages')

@section('content')
    <div class="panel">
        <h2>System updates</h2>

        @if (count($updates) > 0)
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                {{ count($updates) }} update(s) are ready.
            </p>
            <table style="margin-bottom:12px">
                <thead>
                <tr>
                    <th>Package</th>
                    <th>New version</th>
                    <th>Source</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($updates as $update)
                    <tr>
                        <td>{{ $update['name'] }}</td>
                        <td class="muted">{{ $update['version'] }}</td>
                        <td class="muted">{{ $update['origin'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @else
            <p class="muted" style="font-size:13px;margin:0 0 12px">
                No updates found. Refresh the lists to check again.
            </p>
        @endif

        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:10px">
            <form method="POST" action="{{ route('packages.refresh') }}">
                @csrf
                <button type="submit" class="btn ghost">Refresh lists</button>
            </form>

            @if (count($updates) > 0)
                <form method="POST" action="{{ route('packages.upgrade') }}"
                      onsubmit="return confirm('Install all system updates now? This can take a few minutes.');">
                    @csrf
                    <button type="submit" class="btn">Install updates</button>
                </form>
            @endif
        </div>
    </div>

    <div class="panel">
        <h2>PHP versions and ionCube Loader</h2>
        <p class="muted" style="font-size:13px;margin:0 0 8px">
            PHP versions on this server:
            <strong>{{ $phpVersions === [] ? 'none' : implode(', ', $phpVersions) }}</strong>.
        </p>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            ionCube Loader:
            <strong>{{ $ioncubeVersion !== '' ? $ioncubeVersion : 'not installed' }}</strong>.
            Each site can turn it on or off with the other PHP extensions in the PHP selector.
            ionCube has no loader for PHP 8.0 and 8.6.
        </p>

        <form method="POST" action="{{ route('packages.php-setup') }}"
              onsubmit="return confirm('Install the missing PHP versions and the newest ionCube Loader? This can take a few minutes.');">
            @csrf
            <button type="submit" class="btn">Install PHP versions and ionCube</button>
        </form>
        <p class="muted" style="font-size:12px;margin:10px 0 0">
            This adds PHP 5.6 to 8.6 from packages.sury.org and the newest ionCube Loader
            for every PHP version that has a loader. Run install.sh again if the button fails.
        </p>
    </div>

    @include('partials.task-list', ['tasks' => $tasks, 'heading' => 'PHP setup'])

    <div class="panel">
        <h2>Available software</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Only packages on this list can be installed or removed. The list is
            <code>/usr/local/share/freenetly/packages.conf</code>.
        </p>
        <table>
            <thead>
            <tr>
                <th>Package</th>
                <th>Description</th>
                <th>State</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @forelse ($catalog as $package => $description)
                <tr>
                    <td>{{ $package }}</td>
                    <td class="muted">{{ $description }}</td>
                    <td>
                        @if (isset($installedNames[$package]))
                            <span class="badge ok">installed</span>
                        @else
                            <span class="badge off">not installed</span>
                        @endif
                    </td>
                    <td>
                        <div class="row-actions">
                            @if (isset($installedNames[$package]))
                                <form method="POST" action="{{ route('packages.remove') }}" class="inline"
                                      onsubmit="return confirm('Remove {{ $package }}?');">
                                    @csrf
                                    <input type="hidden" name="packages[]" value="{{ $package }}">
                                    <button type="submit" class="btn danger small">Remove</button>
                                </form>
                            @else
                                <form method="POST" action="{{ route('packages.install') }}" class="inline"
                                      onsubmit="return confirm('Install {{ $package }}?');">
                                    @csrf
                                    <input type="hidden" name="packages[]" value="{{ $package }}">
                                    <button type="submit" class="btn ghost small">Install</button>
                                </form>
                            @endif
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="muted">
                        The catalog is missing. Run install.sh again to copy it.
                    </td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Installed packages</h2>
        <form method="GET" action="{{ route('packages.index') }}" style="margin-bottom:12px">
            <div class="field">
                <label>
                    Filter
                    <input type="text" name="q" value="{{ $search }}" placeholder="php, nginx, libssl">
                </label>
                <button type="submit" class="btn ghost">Search</button>
            </div>
        </form>

        <table>
            <thead>
            <tr>
                <th>Package</th>
                <th>Version</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($installed as $package)
                <tr>
                    <td>{{ $package['name'] }}</td>
                    <td class="muted">{{ $package['version'] }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="2" class="muted">No package data on this server.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
        <p class="muted" style="font-size:12px;padding:8px 10px 0">
            Up to 200 packages. Use the filter to narrow the list.
        </p>
    </div>
@endsection
