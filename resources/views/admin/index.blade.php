@extends('layouts.whm')

@section('title', 'Server home')

@section('content')
    @include('partials.alerts', ['alerts' => $alerts])

    <div class="panel">
        <h2>Server information</h2>
        <table>
            <tbody>
            <tr>
                <td>Hostname</td>
                <td>{{ $system['hostname'] }}</td>
                <td>Operating system</td>
                <td>{{ $system['os'] }}</td>
            </tr>
            <tr>
                <td>Kernel</td>
                <td>{{ $system['kernel'] }}</td>
                <td>Uptime</td>
                <td>{{ $system['uptime'] }}</td>
            </tr>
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

    @include('partials.tool-grid', ['sections' => $sections])

    <div class="panel">
        <h2>Service status</h2>
        <table>
            <thead>
            <tr>
                <th>Service</th>
                <th>State</th>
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
                </tr>
            @endforeach
            </tbody>
        </table>
        <p class="muted" style="font-size:12px;padding:8px 10px 0">
            Package installs, updates, restores and user changes are in the
            <a href="{{ \App\Services\PanelPorts::adminBase(request()) }}/activity">activity log</a>.
        </p>
    </div>
@endsection
