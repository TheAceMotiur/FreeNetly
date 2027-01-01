<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Your services expire soon.</h2>

    <p>Hello {{ $recipientName ?: 'there' }},</p>

    <p>This is a friendly reminder that some of your FreeNetly services expire in the next {{ $days }} days.</p>

    @if ($domains->isNotEmpty())
        <h3>Domains</h3>
        <ul>
            @foreach ($domains as $domain)
                <li>
                    {{ $domain->name }} — expires {{ $domain->expires_at?->format('M j, Y') }} ·
                    <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('renewals.quick', now()->addDays(21), ['type' => 'domain', 'id' => $domain->id]) }}">Renew and pay</a>
                </li>
            @endforeach
        </ul>
    @endif

    @if ($orders->isNotEmpty())
        <h3>Hosting</h3>
        <ul>
            @foreach ($orders as $order)
                <li>
                    {{ $order->item_name }}{{ $order->domain ? ' ('.$order->domain.')' : '' }} — renews {{ $order->renews_at?->format('M j, Y') }} ·
                    <a href="{{ \Illuminate\Support\Facades\URL::temporarySignedRoute('renewals.quick', now()->addDays(21), ['type' => 'hosting', 'id' => $order->id]) }}">Renew and pay</a>
                </li>
            @endforeach
        </ul>
    @endif

    <p>Each link creates a renewal invoice in one click. You need to log in first.</p>

    <p><a href="{{ route('dashboard') }}">Go to your dashboard</a></p>

    <p>— FreeNetly</p>
</body>
</html>
