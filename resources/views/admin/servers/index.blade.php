@extends('layouts.admin')

@section('title', 'Servers & quotas')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Servers &amp; quotas.</h1>
        <p>Add every hosting server you own. New accounts spread over the active servers, and each server or group can have an account quota.</p>
    </div>
    <a href="{{ route('admin.integrations.index') }}" class="link-arrow">Default panel in Integrations →</a>
</div>

@php
    $serversUsed = array_sum(array_column($usage, 'used'));
    $ungrouped = $servers->whereNull('server_group_id')->values();
@endphp

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $servers->where('is_active', true)->count() }} / {{ $servers->count() }}</b>
        <span>Active / all servers</span>
    </div>
    <div class="mini-stat">
        <b>{{ $groups->count() }}</b>
        <span>Server groups</span>
    </div>
    <div class="mini-stat">
        <b>{{ $serversUsed }}</b>
        <span>Active accounts on servers</span>
    </div>
    <div class="mini-stat">
        <b>{{ $fullCount }}</b>
        <span>Servers at quota</span>
    </div>
</div>

@if (! $defaultPanel->configured() && $servers->isEmpty())
    <div class="alert alert-error" role="alert">
        No hosting panel is connected. Add servers below, or add the default panel in Integrations. Without a server, new hosting orders cannot create accounts.
    </div>
@endif

@if ($servers->isNotEmpty())
    <div class="card" style="margin-bottom: 18px;">
        <span class="eyebrow">How placement works</span>
        <p class="hint" style="margin-top: 8px;">
            When an order is paid, FreeNetly picks the active server with the most free room.
            A plan that points to a server group uses only the servers in that group.
            A plan with no group can use any active server with free quota.
            When a server or group reaches its quota, it gets no new accounts. The order shows an error with the reason.
        </p>
    </div>
@endif

@foreach ($groups as $group)
    @php $g = $groupUsage[$group->id] ?? ['used' => 0, 'max' => null, 'percent' => null, 'full' => false]; @endphp
    <div class="card" style="margin-bottom: 18px;">
        <div style="display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: flex-start;">
            <div>
                <span class="eyebrow">Server group</span>
                <h2 style="margin-top: 10px; font-size: 22px;">
                    {{ $group->name }}
                    @if (! $group->is_active)
                        <span class="badge badge-pending">Off</span>
                    @elseif ($g['full'])
                        <span class="badge badge-cancelled">Quota full</span>
                    @else
                        <span class="badge badge-active">Active</span>
                    @endif
                </h2>
                @if ($group->description)
                    <p class="hint" style="margin-top: 6px;">{{ $group->description }}</p>
                @endif
                <p class="hint" style="margin-top: 6px;">
                    {{ $g['max'] ? $g['used'].' / '.$g['max'].' accounts used' : $g['used'].' account(s) · no quota' }}
                    @if ($group->plans->isNotEmpty())
                        · Plans: {{ $group->plans->pluck('name')->implode(', ') }}
                    @endif
                </p>
            </div>
            <form method="POST" action="{{ route('admin.servers.groups.destroy', $group) }}" onsubmit="return confirm('Delete server group {{ $group->name }}? Its servers and plans move to Any server.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">Delete group</button>
            </form>
        </div>

        @if ($g['percent'] !== null)
            <div style="height: 8px; background: var(--surface-soft, #eef0f2); border-radius: 99px; overflow: hidden; margin-top: 12px;">
                <div style="width: {{ $g['percent'] }}%; height: 100%; background: {{ $g['full'] ? '#b91c1c' : '#111827' }};"></div>
            </div>
            <p class="hint" style="margin-top: 6px;">{{ $g['percent'] }}% of the group quota used.</p>
        @endif

        @forelse ($group->servers as $server)
            @include('admin.servers._server_row', ['server' => $server, 'usage' => $usage, 'groups' => $groups])
        @empty
            <div class="empty" style="padding: 14px 0 0;">No servers in this group yet. Edit a server below and pick this group, or add a server.</div>
        @endforelse

        <details style="margin-top: 14px;">
            <summary class="hint" style="cursor: pointer;">Edit group</summary>
            <form method="POST" action="{{ route('admin.servers.groups.update', $group) }}" style="margin-top: 12px;">
                @csrf
                @method('PUT')
                <div class="form-grid">
                    <div class="field">
                        <label for="group_name_{{ $group->id }}">Group name</label>
                        <input class="input" id="group_name_{{ $group->id }}" name="name" type="text" value="{{ $group->name }}" maxlength="100" required>
                    </div>
                    <div class="field">
                        <label for="group_max_{{ $group->id }}">Group quota</label>
                        <input class="input" id="group_max_{{ $group->id }}" name="max_accounts" type="number" min="0" max="1000000" value="{{ $group->max_accounts }}" placeholder="0 = no limit">
                        <p class="hint">Maximum active accounts across all servers in this group. Empty or 0 means no limit.</p>
                    </div>
                    <div class="field full">
                        <label for="group_description_{{ $group->id }}">Description</label>
                        <input class="input" id="group_description_{{ $group->id }}" name="description" type="text" value="{{ $group->description }}" maxlength="255">
                    </div>
                    <div class="field full">
                        <label class="check">
                            <input type="checkbox" name="is_active" value="1" @checked($group->is_active)>
                            Group is on (plans can place new accounts here)
                        </label>
                    </div>
                </div>
                <div class="form-actions">
                    <button type="submit" class="btn btn-light btn-sm">Save group</button>
                </div>
            </form>
        </details>
    </div>
@endforeach

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Servers</span>
    <h2 style="margin-top: 10px; font-size: 22px;">No group</h2>
    <p class="hint" style="margin-top: 6px;">Servers without a group can take accounts from plans with "Any server".</p>

    @forelse ($ungrouped as $server)
        @include('admin.servers._server_row', ['server' => $server, 'usage' => $usage, 'groups' => $groups])
    @empty
        <div class="empty" style="padding: 14px 0 0;">No ungrouped servers.</div>
    @endforelse
</div>

<div class="admin-grid" style="display: grid; gap: 18px; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));">
    <div class="card" id="add-server">
        <span class="eyebrow">New server</span>
        <h2 style="margin-top: 10px; font-size: 22px;">Add a server</h2>
        @include('admin.servers._form', [
            'server' => new \App\Models\Server(['is_active' => true, 'priority' => 0]),
            'groups' => $groups,
            'action' => route('admin.servers.store'),
            'method' => 'POST',
            'uid' => 'new',
            'submitLabel' => 'Add server',
        ])
    </div>

    <div class="card" id="add-group">
        <span class="eyebrow">New group</span>
        <h2 style="margin-top: 10px; font-size: 22px;">Add a server group</h2>
        <form method="POST" action="{{ route('admin.servers.groups.store') }}" style="margin-top: 12px;">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="new_group_name">Group name</label>
                    <input class="input" id="new_group_name" name="name" type="text" maxlength="100" placeholder="e.g. EU servers" required>
                </div>
                <div class="field">
                    <label for="new_group_max">Group quota</label>
                    <input class="input" id="new_group_max" name="max_accounts" type="number" min="0" max="1000000" placeholder="0 = no limit">
                    <p class="hint">Maximum active accounts across all servers in this group. Empty or 0 means no limit.</p>
                </div>
                <div class="field full">
                    <label for="new_group_description">Description</label>
                    <input class="input" id="new_group_description" name="description" type="text" maxlength="255" placeholder="Optional">
                </div>
                <div class="field full">
                    <label class="check">
                        <input type="checkbox" name="is_active" value="1" checked>
                        Group is on (plans can place new accounts here)
                    </label>
                </div>
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-light btn-sm">Add group</button>
            </div>
        </form>
    </div>
</div>

<p class="hint" style="margin-top: 16px;">
    The default panel from <a href="{{ route('admin.integrations.index') }}" style="text-decoration: underline; text-underline-offset: 3px;">Integrations</a> still works for old accounts and when no server is added. To spread accounts over several servers, add each server here, sync its packages, then pick a server group on the hosting plan.
</p>
@endsection
