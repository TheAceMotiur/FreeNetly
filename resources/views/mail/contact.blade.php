<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    <h2>New message from the contact form</h2>

    <p><strong>Name:</strong> {{ $senderName }}</p>
    <p><strong>Email:</strong> {{ $senderEmail }}</p>
    <p><strong>Subject:</strong> {{ $topic }}</p>

    <p style="white-space: pre-line;">{{ $bodyText }}</p>

    <p>— FreeNetly contact form</p>
</body>
</html>
