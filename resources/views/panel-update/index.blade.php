@extends('layouts.whm')

@section('title', 'Panel update')

@section('content')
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
                <td>GitHub page</td>
                <td>
                    @if ($github['repo'] !== '')
                        <a href="https://github.com/{{ $github['repo'] }}" target="_blank" rel="noopener">{{ $github['repo'] }}</a>
                    @else
                        not set
                    @endif
                </td>
            </tr>
            </tbody>
        </table>

        <p class="muted" style="font-size:13px;margin:12px 0">
            The panel queues the update. The helper downloads the files from GitHub, installs
            itself, runs Composer and the migrations, then checks the health. A file backup and
            a database snapshot are made first. If a step fails, the old files and the old
            database come back.
        </p>

        @if ($github['error'] !== '')
            <div class="flash err">{{ $github['error'] }}</div>
        @endif

        @if ($github['tag'] !== '')
            <table>
                <tbody>
                <tr>
                    <td>Newest release</td>
                    <td>{{ $github['tag'] }}</td>
                    <td>Published</td>
                    <td class="muted">
                        {{ $github['when'] !== '' ? \Illuminate\Support\Carbon::parse($github['when'])->format('Y-m-d H:i') : 'unknown' }}
                    </td>
                    <td>
                        @if ($github['newer'])
                            <span class="badge ok">new version</span>
                        @else
                            <span class="badge off">up to date</span>
                        @endif
                    </td>
                </tr>
                </tbody>
            </table>
        @endif

        @foreach ($github['sources'] as $choice)
            <form method="POST" action="{{ route('panel-update.store') }}" class="inline"
                  style="margin:8px 8px 0 0"
                  onsubmit="return confirm('Update the panel? The server downloads the files from GitHub and keeps a copy of the current version.');">
                @csrf
                <input type="hidden" name="source" value="{{ $choice['url'] }}">
                <button type="submit" class="btn small">{{ $choice['label'] }}</button>
            </form>
        @endforeach

        <p class="muted" style="font-size:12px;margin:12px 0 0">
            Backups and database snapshots are in {{ config('panel.backup_dir') }}.
        </p>
    </div>

    <div class="panel">
        <h2>Update from the local folder</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The folder the installer was run from. Use this only when the GitHub download is
            not possible.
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
