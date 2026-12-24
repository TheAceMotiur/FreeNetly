@extends('layouts.whm')

@section('title', 'Panel update')

@section('content')
    @php($selected = $update['channels'][$update['channel']] ?? null)

    @if ($error)
        <div class="flash err">{{ $error }}</div>
    @endif

    <div class="panel">
        <h2>Update the panel</h2>
        <table>
            <tbody>
            <tr>
                <td>Version</td>
                <td>{{ $version }}</td>
                <td>Update source</td>
                <td>
                    {{ $update['repo'] !== '' ? $update['repo'] : 'not set' }}
                </td>
            </tr>
            <tr>
                <td>Release type</td>
                <td>{{ $selected['label'] ?? ucfirst($update['channel']) }}</td>
                <td>Update target</td>
                <td>
                    @if ($selected && $selected['found'])
                        release {{ $selected['tag'] }}
                    @else
                        the newest files on the branch
                    @endif
                </td>
            </tr>
            </tbody>
        </table>

        <p class="muted" style="font-size:13px;margin:12px 0">
            The panel queues the update. The helper downloads the files from the update source, installs
            itself, runs Composer and the migrations, then checks the health. A file backup and
            a database snapshot are made first. If a step fails, the old files and the old
            database come back.
        </p>

        @if ($update['error'] !== '')
            <div class="flash err">{{ $update['error'] }}</div>
        @endif

        <p style="font-size:13px;margin:0 0 8px">
            <strong>Release type.</strong> Pick the type of release this panel updates to. Stable is
            the well-checked release. Beta is a release with new code changes that are not fully checked yet.
        </p>

        <form method="POST" action="{{ route('panel-update.channel') }}">
            @csrf
            <table>
                <thead>
                <tr>
                    <th></th>
                    <th>Type</th>
                    <th>Newest release</th>
                    <th>Published</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                @foreach ($update['channels'] as $name => $option)
                    <tr>
                        <td>
                            <input type="radio" name="channel" value="{{ $name }}"
                                   @checked($update['channel'] === $name)
                                   aria-label="{{ $option['label'] }} release type">
                        </td>
                        <td>{{ $option['label'] }}</td>
                        <td>{{ $option['found'] ? $option['tag'] : 'None yet' }}</td>
                        <td class="muted">
                            {{ $option['found'] && $option['when'] !== '' ? \Illuminate\Support\Carbon::parse($option['when'])->format('Y-m-d H:i') : 'unknown' }}
                        </td>
                        <td>
                            @if (! $option['found'])
                                <span class="badge off">no release yet</span>
                            @elseif ($option['newer'])
                                <span class="badge ok">new version available</span>
                            @else
                                <span class="badge off">up to date</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            <button type="submit" class="btn small" style="margin-top:10px">Save release type</button>
        </form>

        @if ($selected && $selected['found'])
            @if ($selected['newer'])
                <form method="POST" action="{{ route('panel-update.store') }}" style="margin-top:12px"
                      onsubmit="return confirm('Update the panel to {{ $selected['tag'] }}? The server downloads the files and keeps a copy of the current version.');">
                    @csrf
                    <input type="hidden" name="channel" value="{{ $update['channel'] }}">
                    <input type="hidden" name="source" value="{{ $selected['url'] }}">
                    <button type="submit" class="btn">Update to {{ strtolower($selected['label']) }} release {{ $selected['tag'] }}</button>
                </form>
            @else
                <p class="muted" style="font-size:13px;margin:12px 0 0">
                    The panel has the newest {{ strtolower($selected['label']) }} release. A newer
                    {{ strtolower($selected['label']) }} version shows here when it is published.
                </p>
            @endif
        @endif

        @if ($update['sources'] !== [] && ($update['error'] !== '' || ! $selected || ! $selected['found']))
            <p class="muted" style="font-size:12px;margin:14px 0 0">
                Use the branch only when a release of this type is not there yet.
            </p>
            @foreach ($update['sources'] as $choice)
                <form method="POST" action="{{ route('panel-update.store') }}" class="inline"
                      style="margin:8px 8px 0 0"
                      onsubmit="return confirm('Update the panel? The server downloads the files and keeps a copy of the current version.');">
                    @csrf
                    <input type="hidden" name="source" value="{{ $choice['url'] }}">
                    <button type="submit" class="btn ghost small">{{ $choice['label'] }}</button>
                </form>
            @endforeach
        @endif

        <p class="muted" style="font-size:12px;margin:12px 0 0">
            Backups and database snapshots are in {{ config('panel.backup_dir') }}.
        </p>
    </div>

    <div class="panel">
        <h2>Update from the local folder</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The folder the installer was run from. Use this only when the download is not
            possible.
        </p>
        <p class="muted" style="font-size:12px;word-break:break-all">{{ $source !== '' ? $source : 'not set' }}</p>

        <form method="POST" action="{{ route('panel-update.store') }}">
            @csrf
            <button type="submit" class="btn" @disabled($source === '')>Update panel</button>
        </form>
    </div>

    <div class="panel">
        <h2>Releases you can go back to</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            Each row is the panel as it was before an update. A rollback puts the files back,
            puts the database of that moment back, and checks the health. A copy of the version
            you leave is saved first. The three newest releases are kept.
        </p>

        @if ($releases === [])
            <p class="muted" style="font-size:13px;margin:0">No release copy yet. Run one update first.</p>
        @else
            <table>
                <thead>
                <tr>
                    <th>Release</th>
                    <th>Made</th>
                    <th>Size</th>
                    <th>Database</th>
                    <th></th>
                </tr>
                </thead>
                <tbody>
                @foreach ($releases as $release)
                    <tr>
                        <td style="word-break:break-all">{{ $release['name'] }}</td>
                        <td class="muted">
                            {{ $release['when'] !== '' ? \Illuminate\Support\Carbon::parse($release['when'])->format('Y-m-d H:i') : 'unknown' }}
                        </td>
                        <td class="muted">{{ \App\Services\SystemInfo::formatBytes($release['size']) }}</td>
                        <td>
                            @if ($release['database'])
                                <span class="badge ok">with snapshot</span>
                            @else
                                <span class="badge off">files only</span>
                            @endif
                        </td>
                        <td>
                            <form method="POST" action="{{ route('panel-update.rollback') }}" class="inline"
                                  onsubmit="return confirm('Go back to {{ $release['name'] }}? The panel files and the panel database of that moment come back.');">
                                @csrf
                                <input type="hidden" name="release" value="{{ $release['name'] }}">
                                <button type="submit" class="btn danger small">Go back</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @include('partials.task-list', ['tasks' => $tasks, 'heading' => 'Panel updates'])

@endsection
