@extends('layouts.admin')

@section('title', 'Hosting accounts')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Hosting accounts.</h1>
        <p>Accounts imported from FreeNetly / WHM. Assign them to customers, and suspend or resume them on the panel.</p>
    </div>
    <div class="actions" style="flex-wrap: wrap;">
        <a href="{{ route('admin.integrations.index') }}" class="btn btn-outline btn-sm">Sync packages</a>
        <form method="POST" action="{{ route('admin.hosting-accounts.usage-check') }}">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Check disk usage now</button>
        </form>
        <form method="POST" action="{{ route('admin.hosting-accounts.import') }}">
            @csrf
            <button type="submit" class="btn btn-light btn-sm">Import from WHM</button>
        </form>
    </div>
</div>

<div class="admin-stats">
    <div class="mini-stat">
        <b>{{ $counts->sum() }}</b>
        <span>Imported accounts</span>
    </div>
    <div class="mini-stat">
        <b>{{ $counts['active'] ?? 0 }}</b>
        <span>Active</span>
    </div>
    <div class="mini-stat">
        <b>{{ $counts['suspended'] ?? 0 }}</b>
        <span>Suspended</span>
    </div>
    <div class="mini-stat">
        <b>{{ $nearLimit->count() }}</b>
        <span>Near the disk limit</span>
    </div>
</div>

@if ($nearLimit->isNotEmpty())
    <div class="card" style="margin-bottom: 18px; border-left: 3px solid #b45309;">
        <span class="eyebrow">Disk space near the limit</span>
        <p class="hint" style="margin-top: 8px;">Customers at 80% or more get an email when they reach 80% and again at 90%. The daily check runs at 08:00. Use "Check disk usage now" to refresh from the panel.</p>
        <div class="table-wrap" style="margin-top: 14px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Domain</th>
                        <th>Customer</th>
                        <th>Disk</th>
                        <th>Use</th>
                        <th>Last alert</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($nearLimit as $account)
                        @php $percent = $account->diskPercent() ?? 0; @endphp
                        <tr>
                            <td class="cell-title">{{ $account->domain }}</td>
                            <td>
                                @if ($account->user)
                                    <div class="cell-title">{{ $account->user->name }}</div>
                                    <div class="cell-sub">{{ $account->user->email }}</div>
                                @else
                                    <div class="cell-sub">Unassigned</div>
                                @endif
                            </td>
                            <td class="num muted">{{ $account->diskLabel() ?? '—' }}</td>
                            <td class="num"><span class="badge badge-{{ $percent >= 90 ? 'cancelled' : 'pending' }}">{{ $percent }}%</span></td>
                            <td class="num muted">
                                @if ($account->usage_alert_level > 0)
                                    {{ $account->usage_alert_level }}% sent {{ $account->usage_alerted_at?->format('M j, Y') }}
                                @else
                                    —
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<form method="GET" action="{{ route('admin.hosting-accounts.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    @if ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Domain, username, customer or package" aria-label="Search hosting accounts" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.hosting-accounts.index', array_filter(['status' => $status])) }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

<div class="filter-tabs">
    <a href="{{ route('admin.hosting-accounts.index', array_filter(['q' => $q])) }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['active', 'suspended'] as $tab)
        <a href="{{ route('admin.hosting-accounts.index', array_filter(['status' => $tab, 'q' => $q])) }}" class="filter-tab {{ $status === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
</div>

@if (session('reset_link'))
    <div class="card" style="margin-bottom: 16px;">
        <span class="eyebrow">Password reset link</span>
        <p class="mono" style="margin-top: 8px; word-break: break-all;">{{ session('reset_link') }}</p>
    </div>
@endif

@if ($accounts->isNotEmpty())
    <form method="POST" action="{{ route('admin.hosting-accounts.bulk') }}" id="bulk-form" class="actions" style="margin-bottom: 16px; flex-wrap: wrap;" onsubmit="return confirm('Run this action on the ticked accounts on the panel?');">
        @csrf
        <select name="action" class="select select-sm" aria-label="Bulk action">
            <option value="suspend">Suspend on panel</option>
            <option value="resume">Resume on panel</option>
            <option value="terminate">Remove from panel</option>
        </select>
        <label class="check" style="margin: 0;">
            <input type="checkbox" name="delete_files" value="1"> Delete site files when removing
        </label>
        <button type="submit" class="btn btn-outline btn-sm">Run on ticked accounts</button>
    </form>
@endif

@if ($accounts->isEmpty())
    <div class="card empty">
        No imported hosting accounts yet. Click "Import from WHM" to load them from the panel.
    </div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th></th>
                    <th>Domain</th>
                    <th>Panel username</th>
                    <th>Package</th>
                    <th>Customer</th>
                    <th>Disk</th>
                    <th>Status</th>
                    <th>Synced</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($accounts as $account)
                    <tr>
                        <td>
                            <input type="checkbox" name="ids[]" value="{{ $account->id }}" form="bulk-form" aria-label="Select {{ $account->domain }}">
                        </td>
                        <td>
                            <div class="cell-title">{{ $account->domain }}</div>
                            @if ($account->email)
                                <div class="cell-sub">{{ $account->email }}</div>
                            @endif
                        </td>
                        <td class="mono muted">
                            {{ $account->username }}
                            @if ($account->ip)
                                <div class="cell-sub">IP {{ $account->ip }}</div>
                            @endif
                        </td>
                        <td class="muted">
                            {{ $account->package ?? '—' }}
                            @if ($account->started_at)
                                <div class="cell-sub">Since {{ $account->started_at->format('M j, Y') }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($account->user)
                                <div class="cell-title">{{ $account->user->name }}</div>
                                <div class="cell-sub">{{ $account->user->email }}</div>
                            @else
                                <div class="cell-sub">Unassigned</div>
                            @endif
                            <form method="POST" action="{{ route('admin.hosting-accounts.assign', $account) }}" class="actions" style="margin-top: 6px;">
                                @csrf
                                @method('PATCH')
                                <select name="user_id" class="select select-sm" aria-label="Customer for {{ $account->domain }}">
                                    <option value="">— Unassigned —</option>
                                    @foreach ($users as $user)
                                        <option value="{{ $user->id }}" @selected($account->user_id === $user->id)>{{ $user->name }} ({{ $user->email }})</option>
                                    @endforeach
                                </select>
                                <button type="submit" class="btn btn-outline btn-sm">Assign</button>
                            </form>
                        </td>
                        <td class="num muted">{{ $account->diskLabel() ?? '—' }}</td>
                        <td>
                            <span class="badge badge-{{ $account->isSuspended() ? 'cancelled' : 'active' }}">{{ $account->statusLabel() }}</span>
                            @if ($account->isSuspended() && $account->suspend_reason)
                                <div class="cell-sub" style="margin-top: 4px; max-width: 200px;">{{ $account->suspend_reason }}</div>
                            @endif
                        </td>
                        <td class="num muted">{{ $account->last_synced_at?->format('M j, Y H:i') ?? '—' }}</td>
                        <td>
                            <div class="actions" style="flex-wrap: wrap;">
                                <a href="{{ route('admin.hosting-accounts.show', $account) }}" class="btn btn-outline btn-sm">Details</a>
                                @unless ($account->isSuspended())
                                    <form method="POST" action="{{ route('admin.hosting-accounts.login', [$account, 'panel']) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-dark btn-sm">Open panel</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.hosting-accounts.login', [$account, 'webmail']) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">Webmail</button>
                                    </form>
                                @endunless
                                <form method="POST" action="{{ route('admin.hosting-accounts.password', $account) }}" onsubmit="return confirm('Set a new password for {{ $account->domain }} and email it to the customer?');">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm">New password</button>
                                </form>
                                <form method="POST" action="{{ route('admin.hosting-accounts.reset-link', $account) }}">
                                    @csrf
                                    <button type="submit" class="btn btn-outline btn-sm">Reset link</button>
                                </form>
                                @if ($account->isSuspended())
                                    <form method="POST" action="{{ route('admin.hosting-accounts.resume', $account) }}">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">Resume</button>
                                    </form>
                                @else
                                    <form method="POST" action="{{ route('admin.hosting-accounts.suspend', $account) }}" onsubmit="return confirm('Suspend {{ $account->domain }} on the panel?');">
                                        @csrf
                                        <button type="submit" class="btn btn-danger btn-sm">Suspend</button>
                                    </form>
                                @endif
                                <form method="POST" action="{{ route('admin.hosting-accounts.destroy', $account) }}" onsubmit="return confirm('Remove {{ $account->domain }} from FreeNetly? The panel account is not changed.');">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn btn-outline btn-sm">Remove</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $accounts->links('partials.pagination') }}
@endif
@endsection
