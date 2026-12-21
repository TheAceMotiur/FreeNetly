@extends('layouts.whm')

@section('title', 'Server home')

@section('content')
    @unless (auth()->user()->hasTwoFactor())
        <div class="notice">
            Two factor login is off for this admin account.
            <a href="{{ route('admin.security.index') }}">Turn it on in Administrator security</a>.
        </div>
    @endunless

    @unless ($quotaActive ?? false)
        <div class="notice">
            Disk quota is off. One site can use the whole disk until you turn it on.
            <a href="{{ route('accounts.index') }}">Turn it on on the Accounts page</a>.
        </div>
    @endunless

    @include('partials.alerts', ['alerts' => $alerts])

    <div class="whm-home-layout">
        <div class="whm-home-main">
            @include('partials.tool-grid', ['sections' => $sections])
        </div>

        <aside class="whm-home-side">
            <section class="dash-card">
                <h2>Server statistics</h2>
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
                        <dt>Kernel</dt>
                        <dd>{{ $system['kernel'] }}</dd>
                    </div>
                    <div>
                        <dt>Uptime</dt>
                        <dd>{{ $system['uptime'] }}</dd>
                    </div>
                    <div>
                        <dt>Apache</dt>
                        <dd>{{ $system['apache'] }}</dd>
                    </div>
                    <div>
                        <dt>MariaDB</dt>
                        <dd>{{ $system['mariadb'] }}</dd>
                    </div>
                    <div>
                        <dt>PHP</dt>
                        <dd>{{ $system['php'] }}</dd>
                    </div>
                    <div>
                        <dt>Timezone</dt>
                        <dd>{{ $system['timezone'] }}</dd>
                    </div>
                </dl>
            </section>

            <section class="dash-card">
                <h2>Service status</h2>
                <div class="whm-service-list">
                    @foreach ($services as $service)
                        <div class="whm-service-row">
                            <span>{{ $service['name'] }}</span>
                            @if ($service['active'])
                                <span class="badge ok">running</span>
                            @else
                                <span class="badge off">{{ $service['state'] }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
                <a class="dash-more" href="{{ route('admin.services.index') }}">Open services <span aria-hidden="true">&rarr;</span></a>
            </section>

            <section class="dash-card">
                <h2>Reselling</h2>
                <p class="muted" style="font-size:13px;margin:0 0 4px">
                    {{ $resellerCount }} {{ $resellerCount === 1 ? 'reseller manages' : 'resellers manage' }}
                    {{ $resellerAccounts }} {{ $resellerAccounts === 1 ? 'account' : 'accounts' }}.
                </p>
                <a class="dash-more" href="{{ route('resellers.index') }}">Open resellers <span aria-hidden="true">&rarr;</span></a>
            </section>
        </aside>
    </div>
@endsection
