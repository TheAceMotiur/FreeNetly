@php
    $u = $usage[$server->id] ?? ['used' => 0, 'max' => null, 'percent' => null, 'full' => false];
@endphp

<div style="border: 1px solid var(--border, #e5e7eb); border-radius: 12px; padding: 14px; margin-top: 12px;">
    <div style="display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: flex-start;">
        <div>
            <div class="cell-title">
                {{ $server->name }}
                @if (! $server->is_active)
                    <span class="badge badge-pending">Off</span>
                @elseif ($u['full'])
                    <span class="badge badge-cancelled">Quota full</span>
                @else
                    <span class="badge badge-active">Active</span>
                @endif
            </div>
            <div class="cell-sub mono">{{ $server->base_url }}@if ($server->group) · {{ $server->group->name }}@endif</div>
            <div class="cell-sub">
                {{ $u['max'] ? $u['used'].' / '.$u['max'].' accounts used' : $u['used'].' account(s) · no quota' }}
                @if ($server->priority > 0) · priority {{ $server->priority }}@endif
            </div>
            @if ($server->last_checked_at)
                <div class="cell-sub">
                    Last check {{ $server->last_checked_at->format('M j, Y H:i') }}:
                    @if ($server->last_check_ok === true)
                        <span style="color: #15803d;">works</span>
                    @elseif ($server->last_check_ok === false)
                        <span style="color: #b91c1c;">failed</span>
                    @else
                        no result
                    @endif
                    @if ($server->last_check_message)
                        — {{ \Illuminate\Support\Str::limit($server->last_check_message, 180) }}
                    @endif
                </div>
            @else
                <div class="cell-sub">Not tested yet.</div>
            @endif
            @if ($server->notes)
                <div class="cell-sub">{{ $server->notes }}</div>
            @endif
        </div>

        <div class="actions" style="flex-wrap: wrap;">
            <form method="POST" action="{{ route('admin.servers.test', $server) }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Test connection</button>
            </form>
            <form method="POST" action="{{ route('admin.servers.packages.sync', $server) }}">
                @csrf
                <button type="submit" class="btn btn-outline btn-sm">Sync packages</button>
            </form>
            <form method="POST" action="{{ route('admin.servers.destroy', $server) }}" onsubmit="return confirm('Delete server {{ $server->name }}? Its synced packages are removed too.');">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
            </form>
        </div>
    </div>

    @if ($u['percent'] !== null)
        <div style="height: 8px; background: var(--surface-soft, #eef0f2); border-radius: 99px; overflow: hidden; margin-top: 12px;">
            <div style="width: {{ $u['percent'] }}%; height: 100%; background: {{ $u['full'] ? '#b91c1c' : '#111827' }};"></div>
        </div>
        <p class="hint" style="margin-top: 6px;">{{ $u['percent'] }}% of the server quota used.</p>
    @endif

    <details style="margin-top: 10px;">
        <summary class="hint" style="cursor: pointer;">Edit server</summary>
        @include('admin.servers._form', [
            'server' => $server,
            'groups' => $groups,
            'action' => route('admin.servers.update', $server),
            'method' => 'PUT',
            'uid' => 's'.$server->id,
            'submitLabel' => 'Save server',
        ])
    </details>
</div>
