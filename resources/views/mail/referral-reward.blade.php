<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Thank you for inviting {{ $friendName }}!</h2>

    <p>Hello {{ $referrer->name }},</p>

    <p>{{ $friendName }} placed a first order with your referral link, so you earned a reward.</p>

    <p>Your coupon code: <strong>{{ $coupon->code }}</strong></p>

    <p>Value: <strong>{{ $coupon->label() }} off</strong> your next order.</p>

    @if ($coupon->expires_at)
        <p>Use it before {{ $coupon->expires_at->format('M j, Y') }}.</p>
    @endif

    <p>Enter the code in the cart before you check out. It works one time.</p>

    <p><a href="{{ route('hosting.index') }}">Pick a plan</a></p>

    <p>— OneNetly</p>
</body>
</html>
