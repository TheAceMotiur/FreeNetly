@if (! config('panel.alerts', true))
    {{-- Alerts are turned off with PANEL_ALERTS=false. --}}
@else
@php
    $alertBox = $alerts ?? ['checked_at' => null, 'items' => []];
    $alertItems = $alertBox['items'] ?? [];
@endphp

@if ($alertItems !== [])
    <div class="panel" style="border-left:4px solid #b42318">
        <h2>Alerts</h2>
        <ul style="margin:0;padding-left:18px">
            @foreach ($alertItems as $alert)
                <li style="margin-bottom:6px">
                    <strong>{{ $alert['level'] === 'crit' ? 'Critical' : ucfirst($alert['level']) }}:</strong>
                    {{ $alert['text'] }}
                </li>
            @endforeach
        </ul>
        @if (! empty($alertBox['checked_at']))
            <p class="muted" style="font-size:12px;margin:8px 0 0">Checked {{ $alertBox['checked_at'] }}.</p>
        @endif
    </div>
@elseif (! empty($alertBox['checked_at']))
    <p class="muted" style="font-size:12px;margin:0 0 12px">No alerts. Checked {{ $alertBox['checked_at'] }}.</p>
@endif
@endif
