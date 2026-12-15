@extends('layouts.app')

@section('title', 'Tools')

@section('content')
    @include('partials.alerts', ['alerts' => $alerts])

    <div class="tool-search">
        <x-icon name="search" />
        <input id="toolSearch" type="search" placeholder="Search tools" aria-label="Search tools" autocomplete="off">
    </div>

    @include('partials.tool-grid', ['sections' => $sections])

    <div class="cards">
        <div class="card">
            <div class="label">Websites</div>
            <div class="value">{{ $websiteCount }}</div>
            <div class="sub"><a href="{{ route('websites.index') }}">Manage websites</a></div>
        </div>
        <div class="card">
            <div class="label">Databases</div>
            <div class="value">{{ $databaseCount }}</div>
            <div class="sub"><a href="{{ route('databases.index') }}">Manage databases</a></div>
        </div>
        <div class="card">
            <div class="label">Mailboxes</div>
            <div class="value">{{ $mailboxCount }}</div>
            <div class="sub"><a href="{{ route('mail.index') }}">Manage e-mail</a></div>
        </div>
        <div class="card">
            <div class="label">Hostname</div>
            <div class="value">{{ $system['hostname'] }}</div>
            <div class="sub">{{ $system['os'] }}</div>
        </div>
        <div class="card">
            <div class="label">Uptime</div>
            <div class="value">{{ $system['uptime'] }}</div>
            <div class="sub">Load: {{ $system['load'] }}</div>
        </div>
    </div>

    <div class="panel">
        <h2>Server</h2>
        <div class="muted">{{ \App\Services\SystemInfo::formatBytes($system['memory_used']) }} memory used of {{ \App\Services\SystemInfo::formatBytes($system['memory_total']) }} ({{ $memoryPercent }}%)</div>
        <div class="bar"><span style="width: {{ $memoryPercent }}%"></span></div>
        <div style="height:14px"></div>
        <div class="muted">{{ \App\Services\SystemInfo::formatBytes($diskUsed) }} disk used of {{ \App\Services\SystemInfo::formatBytes($system['disk_total']) }} ({{ $diskPercent }}%)</div>
        <div class="bar"><span style="width: {{ $diskPercent }}%"></span></div>

        <table style="margin-top:14px">
            <tbody>
            <tr>
                <td>Apache</td>
                <td>{{ $system['apache'] }}</td>
                <td>MariaDB</td>
                <td>{{ $system['mariadb'] }}</td>
            </tr>
            <tr>
                <td>PHP</td>
                <td>{{ $system['php'] }}</td>
                <td>Timezone</td>
                <td>{{ $system['timezone'] }}</td>
            </tr>
            </tbody>
        </table>
    </div>

    <div class="panel">
        <h2>Services</h2>
        <table>
            <thead>
            <tr>
                <th>Service</th>
                <th>State</th>
                <th></th>
            </tr>
            </thead>
            <tbody>
            @foreach ($services as $service)
                <tr>
                    <td>{{ $service['name'] }}</td>
                    <td>
                        @if ($service['active'])
                            <span class="badge ok">running</span>
                        @else
                            <span class="badge off">{{ $service['state'] }}</span>
                        @endif
                    </td>
                    <td style="text-align:right">
                        <a class="btn ghost small" href="{{ route('services.index') }}">Details</a>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
@endsection
