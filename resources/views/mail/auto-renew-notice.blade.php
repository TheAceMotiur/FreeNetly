<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Your hosting renews soon</h2>

    <p>Hello {{ $order->user->name ?? 'there' }},</p>

    <p>Auto-renew is on for <strong>{{ $order->item_name }}</strong>@if ($order->domain) ({{ $order->domain }})@endif.</p>

    <p>We will charge <strong>${{ number_format($amount, 2) }}</strong> on <strong>{{ $order->renews_at?->format('M j, Y') ?? 'the renewal date' }}</strong> using your saved payment method at Polar.</p>

    <p>You get one more month of hosting after the payment.</p>

    <p>Want to stop it? Turn off auto-renew on your dashboard before the charge date. No new charge is made.</p>

    <p><a href="{{ route('dashboard') }}">Open your dashboard</a></p>

    <p>— FreeNetly</p>
</body>
</html>
