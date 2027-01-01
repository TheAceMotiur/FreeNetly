<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Thank you for inviting {{ $friendName }}!</h2>

    <p>Hello {{ $referrer->name }},</p>

    <p>{{ $friendName }} placed a first order with your referral link, so you earned a reward.</p>

    <p>We added <strong>${{ number_format($amount, 2) }}</strong> in account credit to your account.</p>

    <p>Your credit balance is now <strong>${{ number_format($balance, 2) }}</strong>.</p>

    <p>We apply your credit to your next order at checkout. It comes off the invoice total.</p>

    <p><a href="{{ route('hosting.index') }}">Pick a plan</a></p>

    <p>— FreeNetly</p>
</body>
</html>
