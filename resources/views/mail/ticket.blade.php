<!DOCTYPE html>
<html lang="en">
<body style="font-family: Arial, Helvetica, sans-serif; color: #111; line-height: 1.5;">
    @if ($toCustomer)
        <h2>We replied to your ticket #{{ $ticket->id }}</h2>
        <p>Subject: {{ $ticket->subject }}</p>
    @else
        <h2>New message on ticket #{{ $ticket->id }}</h2>
        <p>Customer: {{ $ticket->user->name ?? 'Deleted user' }} ({{ $ticket->user->email ?? 'no email' }})</p>
        <p>Subject: {{ $ticket->subject }}</p>
    @endif

    <blockquote style="border-left: 3px solid #ccc; margin: 0; padding: 8px 14px; white-space: pre-line;">{{ $ticketMessage->body }}</blockquote>

    @if ($toCustomer)
        @if (! empty($replyToAddress))
            <p>You can reply to this email to add a message to your ticket. Keep the subject line as it is.</p>
        @endif
        <p><a href="{{ route('tickets.show', $ticket) }}">Open the ticket</a></p>
    @else
        <p><a href="{{ route('admin.tickets.show', $ticket) }}">Open the ticket in the admin panel</a></p>
    @endif

    <p>— FreeNetly</p>
</body>
</html>
