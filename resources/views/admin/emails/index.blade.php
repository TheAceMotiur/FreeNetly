@extends('layouts.admin')

@section('title', 'Email log')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Email log.</h1>
        <p>Recent emails FreeNetly sent to customers and staff. Failed sends show the error. Use the link on a row to open the invoice or ticket, where you can send the email again.</p>
    </div>
</div>

<form method="GET" action="{{ route('admin.emails.index') }}" class="actions" style="margin-bottom: 16px; max-width: 560px;">
    <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Email, subject or mail name" aria-label="Search emails" style="flex: 1; min-width: 0;">
    <button type="submit" class="btn btn-outline btn-sm">Search</button>
    @if ($q !== '')
        <a href="{{ route('admin.emails.index', array_filter(['status' => $status])) }}" class="btn btn-outline btn-sm">Clear</a>
    @endif
</form>

<div class="actions" style="margin-bottom: 16px; flex-wrap: wrap;">
    <a href="{{ route('admin.emails.index') }}" class="btn btn-sm {{ $status === null ? 'btn-light' : 'btn-outline' }}">All</a>
    @foreach (['sent', 'failed'] as $value)
        <a href="{{ route('admin.emails.index', array_filter(['status' => $value, 'q' => $q])) }}" class="btn btn-sm {{ $status === $value ? 'btn-light' : 'btn-outline' }}">{{ ucfirst($value) }} ({{ (int) ($counts[$value] ?? 0) }})</a>
    @endforeach
</div>

@if ($logs->isEmpty())
    <div class="card empty">No emails in this view yet.</div>
@else
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>When</th>
                    <th>To</th>
                    <th>Subject</th>
                    <th>Mail</th>
                    <th>Status</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($logs as $log)
                    <tr>
                        <td class="num muted">{{ $log->created_at->format('M j, Y H:i') }}</td>
                        <td>
                            <div class="cell-title" style="font-size: 14px;">{{ $log->user->name ?? '—' }}</div>
                            <div class="cell-sub">{{ $log->to_email }}</div>
                        </td>
                        <td>
                            <div style="font-size: 14px;">{{ $log->subject ?? '—' }}</div>
                            @if ($log->error)
                                <div class="cell-sub" style="color: #f87171; max-width: 420px; word-break: break-word;">{{ $log->error }}</div>
                            @endif
                        </td>
                        <td class="mono muted" style="font-size: 12px;">{{ $log->mailable ?? '—' }}</td>
                        <td>
                            <span class="badge badge-{{ $log->status === 'sent' ? 'active' : 'cancelled' }}">{{ ucfirst($log->status) }}</span>
                        </td>
                        <td>
                            @if ($log->relatedUrl())
                                <a href="{{ $log->relatedUrl() }}" class="btn btn-outline btn-sm">{{ $log->relatedLabel() }}</a>
                            @else
                                <span class="muted">—</span>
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
