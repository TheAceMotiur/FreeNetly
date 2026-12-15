@extends($layout)

@section('title', 'Email Disk Usage')

@section('content')
    @include('mail._nav', ['prefix' => $prefix, 'active' => 'email-disk-usage'])

    <div class="panel">
        <h2>Email Disk Usage</h2>
        <p class="muted" style="font-size:13px;margin:0 0 14px">
            The real size of each mailbox on the disk. A mailbox that fills its quota stops
            new mail. Lower the quota or delete old mail in webmail.
        </p>

        <p class="muted" style="font-size:12px;margin:0 0 10px">
            Mail on this server for your mailboxes:
            <strong>{{ \App\Services\SystemInfo::formatBytes($total) }}</strong>
        </p>

        @if ($domains !== [])
            <div style="margin:0 0 14px">
                @foreach ($domains as $domain => $bytes)
                    <span class="badge ok" style="margin:0 6px 6px 0">{{ $domain }}: {{ \App\Services\SystemInfo::formatBytes($bytes) }}</span>
                @endforeach
            </div>
        @endif

        <table class="mail-table">
            <thead>
            <tr>
                <th>Mailbox</th>
                <th>Domain</th>
                <th>Used</th>
                <th>Quota</th>
                <th>Full</th>
            </tr>
            </thead>
            <tbody>
            @forelse ($rows as $row)
                @php($percent = $row['quota'] > 0 ? min(100, (int) round($row['bytes'] * 100 / $row['quota'])) : 0)
                <tr>
                    <td data-label="Mailbox">{{ $row['mailbox']->email }}</td>
                    <td class="muted" data-label="Domain">{{ $row['mailbox']->website?->domain ?? 'removed' }}</td>
                    <td data-label="Used">{{ \App\Services\SystemInfo::formatBytes($row['bytes']) }}</td>
                    <td data-label="Quota">{{ $row['mailbox']->quota_mb }} MB</td>
                    <td data-label="Full">
                        <span class="badge {{ $percent >= 90 ? 'off' : 'ok' }}">{{ $percent }}%</span>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="muted mail-empty">No mailboxes yet.</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
@endsection
