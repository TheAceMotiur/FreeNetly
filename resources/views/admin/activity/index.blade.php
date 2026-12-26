@extends('layouts.admin')

@section('title', 'Activity log')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Activity log.</h1>
        <p>The last admin actions: plans, orders, invoices, promo codes, settings and help articles.</p>
    </div>
</div>

<form method="GET" action="{{ route('admin.activity.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Action, description or admin" aria-label="Search activity" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.activity.index') }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

@if ($logs->isEmpty())
    <div class="card empty">No activity recorded yet.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>Admin</th>
                    <th>Action</th>
                    <th>Description</th>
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
                        <td class="muted">{{ $log->description }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $logs->links('partials.pagination') }}
@endif
@endsection
