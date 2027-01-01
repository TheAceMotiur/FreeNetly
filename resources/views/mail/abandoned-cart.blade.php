<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>You left something in your cart.</h2>

    <p>Your FreeNetly cart is saved. Open this link on any device to bring it back:</p>

    <p><a href="{{ $restoreUrl }}">Restore my cart</a></p>

    @if ($hadPromo)
        <p>Your promo code is saved with the cart. You can also use this link on another device:<br>
        <a href="{{ $promoUrl }}">{{ $promoUrl }}</a></p>
    @endif

    <p>When you are ready, finish the order in a few clicks.</p>

    <p>— FreeNetly</p>
</body>
</html>
