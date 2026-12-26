@extends('layouts.admin')

@section('title', 'Tickets')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Support tickets.</h1>
        <p>Read customer questions, reply, and close tickets when they are done.</p>
    </div>
</div>

<form method="GET" action="{{ route('admin.tickets.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
    @if ($status)
        <input type="hidden" name="status" value="{{ $status }}">
    @endif
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Ticket #, subject or customer" aria-label="Search tickets" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.tickets.index', array_filter(['status' => $status])) }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

<div class="filter-tabs">
    <a href="{{ route('admin.tickets.index', array_filter(['q' => $q])) }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
        All <span class="count">{{ $counts->sum() }}</span>
    </a>
    @foreach (['open', 'answered', 'closed'] as $tab)
        <a href="{{ route('admin.tickets.index', array_filter(['status' => $tab, 'q' => $q])) }}" class="filter-tab {{ $status === $tab ? 'active' : '' }}">
            {{ ucfirst($tab) }} <span class="count">{{ $counts[$tab] ?? 0 }}</span>
        </a>
    @endforeach
</div>

@if ($tickets->isEmpty())
    <div class="card empty">No tickets in this view.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Subject</th>
                    <th>Priority</th>
                    <th>Messages</th>
                    <th>Status</th>
                    <th>Updated</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($tickets as $ticket)
                    <tr>
                        <td class="num">#{{ $ticket->id }}</td>
                        <td>
                            <div class="cell-title">{{ $ticket->user->name ?? 'Deleted user' }}</div>
                            <div class="cell-sub">{{ $ticket->user->email ?? '' }}</div>
                        </td>
                        <td class="cell-title">{{ $ticket->subject }}</td>
                        <td><span class="badge">{{ $ticket->priority }}</span></td>
                        <td class="num muted">{{ $ticket->messages_count }}</td>
                        <td><span class="badge badge-{{ $ticket->status === 'open' ? 'pending' : ($ticket->status === 'answered' ? 'active' : 'cancelled') }}">{{ $ticket->statusLabel() }}</span></td>
                        <td class="num muted">{{ $ticket->updated_at->format('M j, Y H:i') }}</td>
                        <td><a href="{{ route('admin.tickets.show', $ticket) }}" class="btn btn-outline btn-sm">Open</a></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    {{ $tickets->links('partials.pagination') }}
@endif
@endsection
