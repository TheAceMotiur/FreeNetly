<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Support\Activity;
use App\Support\InboundEmail;
use App\Support\Notifier;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Throwable;

/**
 * Receives an email reply for a ticket from a mail forwarding rule. The URL
 * holds a secret code made in Admin -> Integrations. The sender must match
 * the ticket owner.
 */
class InboundEmailController extends Controller
{
    public function __invoke(Request $request, string $secret): Response
    {
        $stored = InboundEmail::secret();

        if ($stored === '') {
            return response('Email replies are not set up.', 503);
        }

        if (! hash_equals($stored, $secret)) {
            return response('Invalid secret.', 403);
        }

        $payload = $request->all();
        $to = $this->field($payload, ['to', 'recipient', 'To', 'envelope-to']);
        $from = $this->field($payload, ['from', 'sender', 'From', 'sender_email']);
        $subject = $this->field($payload, ['subject', 'Subject']);
        $text = $this->field($payload, ['text', 'body-plain', 'stripped-text', 'body', 'plain']);

        if ($to === '' || $from === '' || trim($text) === '') {
            return response('The email needs a recipient, a sender and text.', 422);
        }

        $ticket = null;

        foreach (preg_split('/[,;]/', $to) ?: [] as $candidate) {
            $ticket = InboundEmail::ticketFromAddress(trim($candidate));

            if ($ticket) {
                break;
            }
        }

        // Fallback: the ticket number in the subject, for forwarders that drop the Reply-To address.
        if (! $ticket && preg_match('/ticket\s*#?(\d+)/i', $subject, $matches)) {
            $ticket = Ticket::find((int) $matches[1]);
        }

        if (! $ticket) {
            return response('No ticket matches this email.', 404);
        }

        $sender = $this->emailAddress($from);
        $ticket->loadMissing('user');
        $owner = strtolower(trim((string) $ticket->user?->email));

        if ($owner === '' || $sender === '' || ! hash_equals($owner, strtolower($sender))) {
            return response('The sender does not match the ticket owner.', 403);
        }

        $body = mb_substr(InboundEmail::cleanReply($text), 0, 5000);

        if (trim($body) === '') {
            return response('The email has no text.', 422);
        }

        $message = $ticket->messages()->create([
            'user_id' => $ticket->user_id,
            'body' => $body,
            'is_staff' => false,
        ]);

        $ticket->update(['status' => 'open', 'closed_at' => null]);
        $ticket->load('user');

        try {
            Notifier::ticketActivity($ticket, $message);
        } catch (Throwable $exception) {
            report($exception);
        }

        Activity::log('ticket.email_reply', 'Customer replied by email to ticket #'.$ticket->id.'.', [
            'ticket_id' => $ticket->id,
            'message_id' => $message->id,
        ]);

        return response('Reply added to ticket #'.$ticket->id.'.');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  list<string>  $keys
     */
    private function field(array $payload, array $keys): string
    {
        foreach ($keys as $key) {
            if (! array_key_exists($key, $payload)) {
                continue;
            }

            $value = $payload[$key];

            if (is_array($value)) {
                $value = reset($value);
            }

            if (is_string($value) && trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }

    private function emailAddress(string $value): string
    {
        if (preg_match('/<([^>]+)>/', $value, $matches)) {
            $value = $matches[1];
        }

        $value = strtolower(trim($value));

        return filter_var($value, FILTER_VALIDATE_EMAIL) ? $value : '';
    }
}
