@extends('layouts.app')

@section('title', 'Tools')

@section('content')
    @include('partials.owner-alerts', ['ownerAlerts' => $ownerAlerts ?? []])
    @include('partials.alerts', ['alerts' => $alerts])

    <div class="dashboard-layout">
        <div class="dashboard-main">
            <div class="tool-search">
                <x-icon name="search" />
                <input id="toolSearch" type="search" placeholder="Search tools" aria-label="Search tools" autocomplete="off">
            </div>

            @include('partials.tool-grid', ['sections' => $sections])
        </div>

        <aside class="dashboard-side">
            <section class="dash-card">
                <h2>Account</h2>
                <dl class="dash-list">
                    <div>
                        <dt>Primary domain</dt>
                        <dd>{{ $account['primary_domain'] ?: 'Not set' }}</dd>
                    </div>
                    <div>
                        <dt>Shared IP address</dt>
                        <dd>{{ $account['shared_ip'] }}</dd>
                    </div>
                    <div>
                        <dt>Home directory</dt>
                        <dd><code>{{ $account['home_directory'] }}</code></dd>
                    </div>
                    <div>
                        <dt>Last login IP</dt>
                        <dd>{{ $account['last_login_ip'] ?: 'Not recorded' }}</dd>
                    </div>
                    <div>
                        <dt>Last sign-in</dt>
                        <dd>{{ $account['last_login_at']?->format('Y-m-d H:i') ?? 'Never' }}</dd>
                    </div>
                </dl>
            </section>

            <section class="dash-card">
                <h2>Statistics</h2>
                <dl class="dash-list">
                    @foreach ($stats as $stat)
                        <div>
                            <dt>{{ $stat['label'] }}</dt>
                            <dd>{{ $stat['value'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </section>

            <section class="dash-card">
                <h2>Server information</h2>
                <dl class="dash-list">
                    <div>
                        <dt>Hostname</dt>
                        <dd>{{ $system['hostname'] }}</dd>
                    </div>
                    <div>
                        <dt>Operating system</dt>
                        <dd>{{ $system['os'] }}</dd>
                    </div>
                    <div>
                        <dt>Uptime</dt>
                        <dd>{{ $system['uptime'] }}</dd>
                    </div>
                    <div>
                        <dt>Load</dt>
                        <dd>{{ $system['load'] }}</dd>
                    </div>
                    <div>
                        <dt>Memory</dt>
                        <dd>{{ \App\Services\SystemInfo::formatBytes($system['memory_used']) }} of {{ \App\Services\SystemInfo::formatBytes($system['memory_total']) }} ({{ $memoryPercent }}%)</dd>
                    </div>
                    <div>
                        <dt>Services</dt>
                        <dd>{{ $servicesRunning }} of {{ count($services) }} running</dd>
                    </div>
                </dl>
                <a class="dash-more" href="{{ route('services.index') }}">Open services <span aria-hidden="true">&rarr;</span></a>
            </section>
        </aside>
    </div>
@endsection
