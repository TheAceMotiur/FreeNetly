<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Your hosting account is ready.</h2>

    <p>Hello {{ $account->user->name ?? 'there' }},</p>

    <p>Your hosting account for <strong>{{ $account->domain }}</strong> is active.@if (\App\Support\Subdomains::isSubdomain((string) $account->domain)) This is your free subdomain.@endif These are your login details:</p>

    <p>
        Domain: <strong>{{ $account->domain }}</strong><br>
        Username: <strong>{{ $account->username }}</strong><br>
        Password: <strong>{{ $password }}</strong><br>
        @if ($loginUrl !== '')
            Control panel: <a href="{{ $loginUrl }}">{{ $loginUrl }}</a>
        @endif
    </p>

    <p>You can also open the control panel from the <a href="{{ route('dashboard') }}">Control Panel button on your dashboard</a>.</p>

    <p>Change the password after your first login. Keep it private.</p>

    <p>— FreeNetly</p>
</body>
</html>
