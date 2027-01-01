<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>Your disk space is {{ $level }}% full.</h2>

    <p>Hello {{ $account->user->name ?? 'there' }},</p>

    <p>Your hosting account <strong>{{ $account->domain }}</strong> is using <strong>{{ $percent }}%</strong> of its disk space ({{ $account->diskLabel() ?? 'usage unknown' }}).</p>

    @if ($level >= 90)
        <p>The account is almost full. New uploads, emails and database changes can fail when the limit is reached.</p>
    @else
        <p>Please free some space or move to a larger plan before the account is full.</p>
    @endif

    <p>You can remove old backups, large emails and unused files in your control panel. You can also upgrade your plan from your dashboard.</p>

    <p><a href="{{ route('dashboard') }}">Open your dashboard</a></p>

    <p>— FreeNetly</p>
</body>
</html>
