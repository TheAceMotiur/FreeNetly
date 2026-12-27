@extends('layouts.admin')

@section('title', 'Status page')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Status page.</h1>
        <p>Show if your services work. Post incidents to warn customers. Subscribers get an email for each post.</p>
    </div>
    <a href="{{ route('status.index') }}" class="btn btn-outline btn-sm" target="_blank" rel="noopener">Open public page</a>
</div>

<div class="grid grid-2" style="align-items: start;">
    <div>
        <div class="card" style="margin-bottom: 18px;">
            <span class="eyebrow">Services</span>
            <h2 style="margin-top: 12px; font-size: 22px;">Services on the status page</h2>

            @forelse ($components as $component)
                <form method="POST" action="{{ route('admin.status.components.update', $component) }}" style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-soft);">
                    @csrf
                    <div class="form-grid">
                        <div class="field">
                            <label for="component_name_{{ $component->id }}">Name</label>
                            <input id="component_name_{{ $component->id }}" type="text" name="name" class="input" value="{{ $component->name }}" required maxlength="100">
                        </div>
                        <div class="field">
                            <label for="component_status_{{ $component->id }}">Status</label>
                            <select id="component_status_{{ $component->id }}" name="status" class="select">
                                @foreach ($statuses as $value => $label)
                                    <option value="{{ $value }}" @selected($component->status === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="field">
                            <label for="component_order_{{ $component->id }}">Order</label>
                            <input id="component_order_{{ $component->id }}" type="number" name="sort_order" class="input" value="{{ $component->sort_order }}" min="0" max="999">
                        </div>
                        <div class="field">
                            <label for="component_description_{{ $component->id }}">Short description</label>
                            <input id="component_description_{{ $component->id }}" type="text" name="description" class="input" value="{{ $component->description }}" maxlength="190" placeholder="Websites, email, DNS">
                        </div>
                    </div>
                    <div class="form-actions" style="margin-top: 12px;">
                        <button type="submit" class="btn btn-light btn-sm">Save service</button>
                    </div>
                </form>
                <form method="POST" action="{{ route('admin.status.components.destroy', $component) }}" onsubmit="return confirm('Remove {{ $component->name }} from the status page?');" style="margin-top: 8px;">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-outline btn-sm">Remove service</button>
                </form>
            @empty
                <p class="hint" style="margin-top: 12px;">No services yet. Add your first service below.</p>
            @endforelse
        </div>

        <form method="POST" action="{{ route('admin.status.components.store') }}" class="card">
            @csrf
            <span class="eyebrow">Add a service</span>
            <div class="form-grid" style="margin-top: 14px;">
                <div class="field">
                    <label for="new_component_name">Name</label>
                    <input id="new_component_name" type="text" name="name" class="input" value="{{ old('name') }}" required maxlength="100" placeholder="Shared hosting">
                </div>
                <div class="field">
                    <label for="new_component_status">Status</label>
                    <select id="new_component_status" name="status" class="select">
                        @foreach ($statuses as $value => $label)
                            <option value="{{ $value }}" @selected($value === 'operational')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="new_component_order">Order</label>
                    <input id="new_component_order" type="number" name="sort_order" class="input" value="0" min="0" max="999">
                </div>
                <div class="field">
                    <label for="new_component_description">Short description</label>
                    <input id="new_component_description" type="text" name="description" class="input" value="{{ old('description') }}" maxlength="190" placeholder="Websites and databases">
                </div>
            </div>
            <div class="form-actions" style="margin-top: 12px;">
                <button type="submit" class="btn btn-light btn-sm">Add service</button>
            </div>
        </form>
    </div>

    <div>
        <form method="POST" action="{{ route('admin.status.incidents.store') }}" class="card" style="margin-bottom: 18px;">
            @csrf
            <span class="eyebrow">Post an incident</span>
            <h2 style="margin-top: 12px; font-size: 22px;">New incident</h2>
            <p class="hint" style="margin-top: 8px;">Subscribers get an email now. {{ $subscriberCount }} subscriber(s) get status emails.</p>

            <div class="form-grid" style="margin-top: 14px;">
                <div class="field full">
                    <label for="incident_title">Title</label>
                    <input id="incident_title" type="text" name="title" class="input" value="{{ old('title') }}" required maxlength="150" placeholder="Slow websites on shared hosting">
                </div>
                <div class="field">
                    <label for="incident_severity">Severity</label>
                    <select id="incident_severity" name="severity" class="select">
                        @foreach ($severities as $value => $label)
                            <option value="{{ $value }}" @selected($value === 'minor')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field">
                    <label for="incident_status">Status</label>
                    <select id="incident_status" name="status" class="select">
                        @foreach ($incidentStatuses as $value => $label)
                            <option value="{{ $value }}" @selected($value === 'investigating')>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="field full">
                    <label for="incident_started_at">Start time (optional)</label>
                    <input id="incident_started_at" type="datetime-local" name="started_at" class="input" value="{{ old('started_at') }}">
                </div>
                @if ($components->isNotEmpty())
                    <div class="field full">
                        <label>Services affected</label>
                        @php
                            $oldComponents = array_map('intval', (array) old('components', []));
                        @endphp
                        @foreach ($components as $component)
                            @php
                                $isChecked = in_array($component->id, $oldComponents, true);
                            @endphp
                            <label class="check" style="display: block; margin-top: 6px;">
                                <input type="checkbox" name="components[]" value="{{ $component->id }}" @checked($isChecked)>
                                {{ $component->name }}
                            </label>
                        @endforeach
                    </div>
                @endif
                <div class="field full">
                    <label for="incident_body">What happened?</label>
                    <textarea id="incident_body" name="body" class="input" rows="4" required maxlength="5000">{{ old('body') }}</textarea>
                </div>
            </div>
            <div class="form-actions" style="margin-top: 12px;">
                <button type="submit" class="btn btn-light btn-sm">Post incident</button>
            </div>
        </form>

        <div class="card">
            <span class="eyebrow">Recent incidents</span>
            @forelse ($incidents as $incident)
                <div style="margin-top: 16px; padding-top: 16px; border-top: 1px solid var(--border-soft);">
                    <div style="display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: baseline;">
                        <div class="cell-title">{{ $incident->title }}</div>
                        <span class="badge badge-{{ $incident->isResolved() ? 'active' : 'pending' }}">{{ $incident->statusLabel() }}</span>
                    </div>
                    <div class="cell-sub" style="margin-top: 4px;">{{ $incident->severityLabel() }} · Started {{ $incident->started_at?->format('M j, Y H:i') ?? '—' }}</div>

                    @foreach ($incident->updates as $update)
                        <div style="margin-top: 8px; padding-left: 10px; border-left: 2px solid var(--border-soft);">
                            <div class="cell-sub">{{ $update->statusLabel() }} · {{ $update->created_at->format('M j, H:i') }}</div>
                            <div style="font-size: 14px; white-space: pre-line; margin-top: 2px;">{{ $update->body }}</div>
                        </div>
                    @endforeach

                    <form method="POST" action="{{ route('admin.status.incidents.update', $incident) }}" style="margin-top: 12px;">
                        @csrf
                        <div class="form-grid">
                            <div class="field">
                                <label for="update_status_{{ $incident->id }}">New status</label>
                                <select id="update_status_{{ $incident->id }}" name="status" class="select">
                                    @foreach ($incidentStatuses as $value => $label)
                                        <option value="{{ $value }}" @selected($incident->status === $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="field full">
                                <label for="update_body_{{ $incident->id }}">Update text</label>
                                <textarea id="update_body_{{ $incident->id }}" name="body" class="input" rows="2" required maxlength="5000" placeholder="What changed?"></textarea>
                            </div>
                        </div>
                        <div class="form-actions" style="margin-top: 10px;">
                            <button type="submit" class="btn btn-outline btn-sm">Post update</button>
                        </div>
                    </form>
                </div>
            @empty
                <p class="hint" style="margin-top: 12px;">No incidents yet.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
