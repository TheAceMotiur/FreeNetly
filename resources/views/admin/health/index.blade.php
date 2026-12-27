@extends('layouts.admin')

@section('title', 'Health & backups')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">System</span>
        <h1>Health &amp; backups.</h1>
        <p>Check every connection in one place, see recent errors, and keep a backup close.</p>
    </div>
    <a href="{{ route('admin.integrations.index') }}" class="btn btn-outline btn-sm">Open integrations</a>
</div>

@if ($pendingPaid > 0)
    <div class="card" style="margin-bottom: 18px; border-color: rgba(248, 113, 113, 0.35);">
        <div class="cell-title">{{ $pendingPaid }} paid invoice(s) still have pending orders.</div>
        <p class="hint" style="margin-top: 6px;">The customer paid, but a hosting account or domain still waits for activation. Retry the activation so no paid order is left behind.</p>
        <form method="POST" action="{{ route('admin.invoices.retry-pending') }}" style="margin-top: 12px;">
            @csrf
            <button type="submit" class="btn btn-light btn-sm">Retry pending orders</button>
        </form>
    </div>
@endif

<div class="admin-stats">
    @foreach ($checks as $check)
        <div class="mini-stat">
            <b>{{ $check['ok'] ? 'OK' : 'Check' }}</b>
            <span>{{ $check['name'] }}</span>
        </div>
    @endforeach
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Connections</span>
    <div class="table-wrap" style="margin-top: 14px;">
        <table class="table">
            <thead>
                <tr>
                    <th>Service</th>
                    <th>State</th>
                    <th>Details</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($checks as $check)
                    <tr>
                        <td class="cell-title">{{ $check['name'] }}</td>
                        <td>
                            <span class="badge {{ $check['ok'] ? 'badge-active' : 'badge-cancelled' }}">{{ $check['ok'] ? 'OK' : 'Needs attention' }}</span>
                        </td>
                        <td class="muted" style="font-size: 14px;">{{ $check['detail'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    @if (! $polarReady)
        <p class="hint" style="margin-top: 12px;">Polar needs both an access token and a webhook secret. Without the webhook secret, payments are not marked paid by Polar messages. The scheduled check can still find them every 15 minutes.</p>
    @endif
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Backups</span>
    <p class="hint" style="margin-top: 8px;">A backup holds the database and the files in storage/app/private (such as ticket attachments). One backup runs every day at 02:00 and the newest 7 are kept.</p>
    <form method="POST" action="{{ route('admin.backups.create') }}" style="margin-top: 12px;">
        @csrf
        <button type="submit" class="btn btn-light btn-sm">Create backup now</button>
    </form>

    @if (empty($backups))
        <p class="hint" style="margin-top: 14px;">No backups yet.</p>
    @else
        <div class="table-wrap" style="margin-top: 14px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>File</th>
                        <th>Size</th>
                        <th>Created</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($backups as $backup)
                        <tr>
                            <td class="mono" style="font-size: 13px;">{{ $backup['name'] }}</td>
                            <td class="num muted">{{ number_format($backup['size'] / 1024, 0) }} KB</td>
                            <td class="num muted">{{ date('M j, Y H:i', $backup['created']) }}</td>
                            <td><a href="{{ route('admin.backups.download', $backup['name']) }}" class="btn btn-outline btn-sm">Download</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>

<div class="card">
    <span class="eyebrow">Recent errors</span>
    @if (empty($recentErrors))
        <p class="hint" style="margin-top: 10px;">No error lines in the Laravel log.</p>
    @else
        <p class="hint" style="margin-top: 8px;">The last error lines from storage/logs/laravel.log.</p>
        <div style="margin-top: 12px; font-family: monospace; font-size: 12px; line-height: 1.5; word-break: break-word;">
            @foreach ($recentErrors as $error)
                <div style="padding: 6px 0; border-bottom: 1px solid var(--border-soft);">{{ $error }}</div>
            @endforeach
        </div>
    @endif
</div>
@endsection
