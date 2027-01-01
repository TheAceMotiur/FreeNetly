@extends('layouts.admin')

@section('title', 'Uptime monitors')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Uptime monitors.</h1>
        <p>We check these addresses every five minutes. Two failures in a row open an incident on the status page and email subscribers. A working check resolves it again.</p>
    </div>
    <a href="{{ route('admin.status.index') }}" class="btn btn-outline btn-sm">Status page</a>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $stats['up'] }}</b>
        <span>Up</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['down'] }}</b>
        <span>Down</span>
    </div>
    <div class="mini-stat">
        <b>{{ $stats['unknown'] }}</b>
        <span>Not checked yet</span>
    </div>
</div>

<form method="POST" action="{{ route('admin.monitors.store') }}" class="card" style="margin-bottom: 18px;">
    @csrf
    <span class="eyebrow">Add a monitor</span>
    <div class="form-grid" style="margin-top: 14px;">
        <div class="field">
            <label for="monitor_name">Name</label>
            <input id="monitor_name" type="text" name="name" class="input" value="{{ old('name') }}" required maxlength="120" placeholder="Main website">
        </div>
        <div class="field">
            <label for="monitor_url">Address to check</label>
            <input id="monitor_url" type="url" name="url" class="input" value="{{ old('url') }}" required maxlength="500" placeholder="https://freenetly.com">
        </div>
        <div class="field">
            <label for="monitor_component">Status page service (optional)</label>
            <select id="monitor_component" name="component_id" class="select">
                <option value="">— None —</option>
                @foreach ($components as $component)
                    <option value="{{ $component->id }}" @selected((string) old('component_id') === (string) $component->id)>{{ $component->name }}</option>
                @endforeach
            </select>
            <p class="hint">When the check fails, the linked service turns to Major outage. When it works again, the service turns back to Operational.</p>
        </div>
        <div class="field">
            <label class="check" style="margin-top: 30px;">
                <input type="hidden" name="is_active" value="0">
                <input type="checkbox" name="is_active" value="1" checked>
                Check this monitor
            </label>
        </div>
    </div>
    <div class="form-actions" style="margin-top: 12px;">
        <button type="submit" class="btn btn-light btn-sm">Add monitor</button>
    </div>
</form>

@if ($monitors->isEmpty())
    <div class="card empty">No monitors yet. Add the address of your main website and your help center first.</div>
@else
    @foreach ($monitors as $monitor)
        <div class="card" style="margin-bottom: 16px;">
            <div style="display: flex; flex-wrap: wrap; gap: 10px; align-items: center; justify-content: space-between;">
                <div>
                    <div class="cell-title">
                        {{ $monitor->name }}
                        <span class="badge {{ $monitor->badgeClass() }}" style="margin-left: 6px;">{{ $monitor->statusLabel() }}</span>
                        @if (! $monitor->is_active)
                            <span class="badge" style="margin-left: 4px;">Paused</span>
                        @endif
                    </div>
                    <div class="cell-sub">
                        <a href="{{ $monitor->url }}" target="_blank" rel="noopener" style="color: inherit; text-decoration: underline;">{{ $monitor->url }}</a>
                        @if ($monitor->component)
                            · Service: {{ $monitor->component->name }}
                        @endif
                    </div>
                    <div class="cell-sub" style="margin-top: 4px;">
                        @if ($monitor->last_checked_at)
                            Last check {{ $monitor->last_checked_at->format('M j, H:i') }}
                            @if ($monitor->last_status_code)
                                · HTTP {{ $monitor->last_status_code }}
                            @endif
                            @if ($monitor->last_response_ms !== null)
                                · {{ $monitor->last_response_ms }} ms
                            @endif
                            @if ($monitor->consecutive_failures > 0)
                                · {{ $monitor->consecutive_failures }} failure(s) in a row
                            @endif
                        @else
                            Not checked yet
                        @endif
                    </div>
                    @if ($monitor->last_error)
                        <div class="cell-sub" style="color: #f87171; margin-top: 4px; word-break: break-word;">{{ $monitor->last_error }}</div>
                    @endif
                    @if ($monitor->incident)
                        <div class="cell-sub" style="margin-top: 6px;">
                            Open incident:
                            <a href="{{ route('admin.status.index') }}" style="color: inherit; text-decoration: underline;">{{ $monitor->incident->title }}</a>
                            · <a href="{{ route('status.index') }}" target="_blank" rel="noopener" style="color: inherit; text-decoration: underline;">public page</a>
                        </div>
                    @endif
                </div>
                <div class="actions">
                    <form method="POST" action="{{ route('admin.monitors.check', $monitor) }}">
                        @csrf
                        <button type="submit" class="btn btn-light btn-sm">Check now</button>
                    </form>
                    <form method="POST" action="{{ route('admin.monitors.destroy', $monitor) }}" onsubmit="return confirm('Delete monitor {{ $monitor->name }}? Past incidents stay on the status page.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" class="btn btn-outline btn-sm">Delete</button>
                    </form>
                </div>
            </div>

            <details style="margin-top: 14px;">
                <summary class="hint" style="cursor: pointer;">Edit monitor</summary>
                <form method="POST" action="{{ route('admin.monitors.update', $monitor) }}" style="margin-top: 12px;">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="name_{{ $monitor->id }}">Name</label>
                            <input id="name_{{ $monitor->id }}" type="text" name="name" class="input" value="{{ $monitor->name }}" required maxlength="120">
                        </div>
                        <div class="field">
                            <label for="url_{{ $monitor->id }}">Address to check</label>
                            <input id="url_{{ $monitor->id }}" type="url" name="url" class="input" value="{{ $monitor->url }}" required maxlength="500">
                        </div>
                        <div class="field">
                            <label for="component_{{ $monitor->id }}">Status page service</label>
                            <select id="component_{{ $monitor->id }}" name="component_id" class="select">
                                <option value="">— None —</option>
                                @foreach ($components as $component)
                                    <option value="{{ $component->id }}" @selected((int) $monitor->component_id === $component->id)>{{ $component->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label class="check" style="margin-top: 30px;">
                                <input type="hidden" name="is_active" value="0">
                                <input type="checkbox" name="is_active" value="1" @checked($monitor->is_active)>
                                Check this monitor
                            </label>
                        </div>
                    </div>
                    <div class="form-actions" style="margin-top: 12px;">
                        <button type="submit" class="btn btn-outline btn-sm">Save monitor</button>
                    </div>
                </form>
            </details>
        </div>
    @endforeach
@endif
@endsection
