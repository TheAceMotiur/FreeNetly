@php
    $status = 500;

    if (isset($exception) && method_exists($exception, 'getStatusCode')) {
        $status = (int) $exception->getStatusCode();
    }

    $messages = [
        401 => 'Sign in first to open this page.',
        403 => 'You do not have access to this page.',
        404 => 'This page does not exist. Check the address, then try again.',
        405 => 'That action is not allowed on this page.',
        419 => 'The page was open too long. Go back, reload the page and try again.',
        429 => 'Too many tries. Wait a minute, then try again.',
        500 => 'The panel hit a problem. Try again. An admin can read the panel log.',
        502 => 'The server gave a bad answer. Try again in a moment.',
        503 => 'The panel is under maintenance. Try again soon.',
        504 => 'The server took too long to answer. Try again.',
    ];

    $text = $messages[$status] ?? 'Something went wrong. Try again.';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $status }} · {{ config('app.name') }}</title>
    @include('partials.styles')
</head>
<body>
<div class="login">
    <div class="box" style="text-align:center">
        <h1>FreeNetly</h1>
        <p style="font-size:42px;font-weight:700;color:var(--ink);margin:14px 0 6px">{{ $status }}</p>
        <p>{{ $text }}</p>
        <a class="btn" href="{{ url('/') }}" style="width:100%;justify-content:center;margin-top:6px">Back to the panel</a>
    </div>
</div>
</body>
</html>
