@php($adminPanel = $prefix === 'admin.services')

<div class="panel">
    <h2>System services</h2>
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
                    @if (auth()->user()->isAdmin() && in_array($service['name'], $whitelist, true))
                        <form method="POST" action="{{ route($prefix.'.restart') }}" class="inline"
                              onsubmit="return confirm('Restart {{ $service['name'] }}? Sites are offline for a moment.');">
                            @csrf
                            <input type="hidden" name="name" value="{{ $service['name'] }}">
                            <button type="submit" class="btn ghost small">Restart</button>
                        </form>
                    @endif
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>

@if ($adminPanel || auth()->user()->isAdmin())
    <div class="panel">
        <h2>Server time</h2>
        <p class="muted" style="font-size:13px;margin:0 0 12px">
            Current timezone: <strong>{{ $timezone }}</strong>
        </p>
        <form method="POST" action="{{ route($prefix.'.timezone') }}">
            @csrf
            <div class="field">
                <label>
                    Timezone
                    <select name="timezone">
                        @foreach ($timezones as $zone)
                            <option value="{{ $zone }}" @selected($zone === $timezone)>{{ $zone }}</option>
                        @endforeach
                    </select>
                </label>
                <button type="submit" class="btn">Save timezone</button>
            </div>
        </form>
    </div>
@endif

<div class="panel">
    <h2>Notes</h2>
    <p class="muted" style="font-size:14px;margin:0 0 14px">
        @if (auth()->user()->isAdmin())
            Restarts run through the panel helper with a fixed service list.
            Package installs and updates are on the Packages page.
        @else
            Only a server admin can restart a service. Ask support if your site is offline.
        @endif
        To see why a service stopped, check its log:
        <code>/var/log/apache2/error.log</code> or <code>/var/log/mysql/error.log</code>.
    </p>
</div>
