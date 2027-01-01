<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>New login to your account</h2>

    <p>Hello {{ $name }},</p>

    <p>Your FreeNetly account was just used to log in from a new place.</p>

    <ul>
        <li>Time: {{ $when }}</li>
        <li>IP address: {{ $ip }}</li>
        <li>Browser: {{ $device }}</li>
    </ul>

    <p>If this was you, no action is needed. If it was not you, change your password now and contact support.</p>

    <p><a href="{{ route('profile.edit') }}">Open your profile</a></p>

    <p>— FreeNetly</p>
</body>
</html>
