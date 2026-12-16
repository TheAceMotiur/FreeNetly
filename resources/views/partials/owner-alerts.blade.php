@if (! empty($ownerAlerts))
    <div class="panel" style="border-left:4px solid #b42318">
        <h2>Your alerts</h2>
        <ul style="margin:0;padding-left:18px">
            @foreach ($ownerAlerts as $alert)
                <li style="margin-bottom:6px">
                    <strong>{{ $alert->level === 'crit' ? 'Critical' : 'Warning' }}:</strong>
                    {{ $alert->text }}
                </li>
            @endforeach
        </ul>
        <p class="muted" style="font-size:12px;margin:8px 0 0">
            These alerts belong to this account. The panel checks them every hour.
        </p>
    </div>
@endif
