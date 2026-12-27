@extends('layouts.admin')

@section('title', 'Activity log')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Activity log.</h1>
        <p>The last admin actions: plans, add-ons, orders, invoices, promo codes, roles, settings and help articles. Key changes show the old and new value.</p>
    </div>
</div>

<form method="GET" action="{{ route('admin.activity.index') }}" class="card" style="margin-bottom: 16px;">
    <div class="form-grid">
        <div class="field">
            <label for="q">Search</label>
            <input id="q" type="search" name="q" value="{{ $q }}" class="input" placeholder="Action, description, old value or admin">
        </div>
        <div class="field">
            <label for="action">Area</label>
            <select id="action" name="action" class="select">
                <option value="">All areas</option>
                @foreach ($groups as $group)
                    <option value="{{ $group }}" @selected($action === $group)>{{ ucfirst(str_replace('.', ' ', $group)) }}</option>
                @endforeach
            </select>
        </div>
        <div class="field">
            <label for="from">From date</label>
            <input id="from" type="date" name="from" value="{{ $from }}" class="input">
        </div>
        <div class="field">
            <label for="to">To date</label>
            <input id="to" type="date" name="to" value="{{ $to }}" class="input">
        </div>
    </div>
    <div class="form-actions" style="margin-top: 12px;">
        <button type="submit" class="btn btn-light btn-sm">Apply filters</button>
        @if ($q !== '' || $action !== '' || $from !== null || $to !== null)
            <a href="{{ route('admin.activity.index') }}" class="btn btn-outline btn-sm">Clear</a>
        @endif
    </div>
</form>

@if ($logs->isEmpty())
    <div class="card empty">No activity matches these filters.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Admin</th>
                    <th>Action</th>
                    <th>Description and changes</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="num muted" style="white-space: nowrap;">{{ $log->created_at->format('M j, Y H:i') }}</td>
                        <td>
                            <div class="cell-title">{{ $log->user->name ?? 'System' }}</div>
                            <div class="cell-sub">{{ $log->user->email ?? '' }}</div>
                        </td>
                        <td><span class="badge">{{ $log->action }}</span></td>
                        <td class="muted">
                            <div>{{ $log->description }}</div>
                            @if (! empty($log->changes))
                                <div style="margin-top: 8px; display: grid; gap: 4px;">
                                    @foreach ($log->changes as $field => $change)
                                        <div style="font-size: 13px;">
                                            <span class="mono">{{ str_replace('_', ' ', $field) }}</span>:
                                            <span style="text-decoration: line-through;">{{ $change['old'] !== '' ? $change['old'] : 'empty' }}</span>
                                            →
                                            <b>{{ $change['new'] !== '' ? $change['new'] : 'empty' }}</b>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $logs->links('partials.pagination') }}
@endif
@endsection
