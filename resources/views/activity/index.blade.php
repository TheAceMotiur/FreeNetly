@extends('layouts.whm')

@section('title', 'Activity log')

@section('content')
    <div class="panel">
        <h2>Recent changes</h2>

        <form method="GET" action="{{ route('activity.index') }}" class="field" style="margin-bottom:12px">
            <label style="max-width:240px">
                Show
                <select name="reseller">
                    <option value="">All changes</option>
                    <option value="none" @selected($filters['reseller'] === 'none')>No reseller</option>
                    @foreach ($resellers as $reseller)
                        <option value="{{ $reseller->id }}" @selected($filters['reseller'] === (string) $reseller->id)>
                            {{ $reseller->domain }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label style="max-width:220px">
                User
                <select name="user">
                    <option value="">Every user</option>
                    @foreach ($users as $person)
                        <option value="{{ $person->id }}" @selected($filters['user'] === (string) $person->id)>
                            {{ $person->email }}
                        </option>
                    @endforeach
                </select>
            </label>
            <label style="max-width:200px">
                Action or text
                <input type="search" name="action" value="{{ $filters['action'] }}" placeholder="for example mail.create">
            </label>
            <label style="max-width:170px">
                From
                <input type="date" name="from" value="{{ $filters['from'] }}">
            </label>
            <label style="max-width:170px">
                To
                <input type="date" name="to" value="{{ $filters['to'] }}">
            </label>
            <button type="submit" class="btn">Filter</button>
            <a class="btn ghost small" href="{{ route('activity.index') }}">Clear</a>
        </form>

        <table>
            <thead>
            <tr>
                <th>Time</th>
                <th>User</th>
                <th>Reseller</th>
                <th>Action</th>
                <th>Details</th>
                <th>IP</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($entries as $entry)
                <tr>
                    <td class="muted" style="white-space:nowrap">{{ $entry->created_at?->format('Y-m-d H:i:s') }}</td>
                    <td>{{ $entry->user?->email ?? 'system' }}</td>
                    <td class="muted">{{ $entry->reseller?->domain ?? '—' }}</td>
                    <td><code>{{ $entry->action }}</code></td>
                    <td>{{ $entry->description }}</td>
                    <td class="muted">{{ $entry->ip ?? '-' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="muted">No activity matches this filter.</td>
                </tr>
            @endforelse
            </tbody>
        </table>

        @if ($entries->hasPages())
            <div class="pager">
                <div>
                    @if ($entries->previousPageUrl())
                        <a class="btn ghost small" href="{{ $entries->previousPageUrl() }}">Newer</a>
                    @endif
                </div>
                <div class="muted" style="font-size:13px">Page {{ $entries->currentPage() }} of {{ $entries->lastPage() }}</div>
                <div>
                    @if ($entries->nextPageUrl())
                        <a class="btn ghost small" href="{{ $entries->nextPageUrl() }}">Older</a>
                    @endif
                </div>
            </div>
        @endif
    </div>
@endsection
