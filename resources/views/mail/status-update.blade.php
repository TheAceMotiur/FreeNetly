<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>{{ $incident->title }}</h2>

    <p><b>Status: {{ $update->statusLabel() }}</b> · Severity: {{ $incident->severityLabel() }}</p>

    <p style="white-space: pre-line;">{{ $update->body }}</p>

    @php
        $names = $incident->componentNames();
    @endphp

    @if ($names !== [])
        <p>Services affected: {{ implode(', ', $names) }}</p>
    @endif

    <p>Started: {{ $incident->started_at?->format('M j, Y H:i') ?? 'just now' }}</p>

    <p><a href="{{ route('status.index') }}">Open the status page</a></p>

    <p style="font-size: 12px; color: #555;">
        You get this email because you subscribed to FreeNetly status updates.
        @if (! empty($unsubscribeUrl))
            <a href="{{ $unsubscribeUrl }}">Stop these emails</a>
        @endif
    </p>

    <p>— FreeNetly</p>
</body>
</html>
