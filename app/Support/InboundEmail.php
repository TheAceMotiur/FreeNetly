<?php

namespace App\Support;

use App\Models\Ticket;

/**
 * Reply-by-email for support tickets. Each customer email gets a Reply-To
 * address with a signed ticket token. A mail forwarder posts the reply to
 * the webhook, and the controller turns it into a ticket message.
 */
class InboundEmail
{
    public static function secret(): string
    {
        return trim((string) Settings::get('inbound_email_secret', ''));
    }

    /**
     * Domain used in the Reply-To address, for example replies.freenetly.com.
     */
    public static function replyDomain(): string
    {
        $domain = strtolower(trim((string) Settings::get('inbound_reply_domain', '')));

        if ($domain !== '') {
            return $domain;
        }

        $from = trim((string) Settings::get('mail_from_address', (string) config('mail.from.address')));
        $at = strrpos($from, '@');

        return $at === false ? '' : strtolower(substr($from, $at + 1));
    }

    public static function token(int $ticketId): string
    {
        return substr(hash_hmac('sha256', 'ticket|'.$ticketId, (string) config('app.key')), 0, 16);
    }

    public static function replyAddress(Ticket $ticket): ?string
    {
        $domain = self::replyDomain();

        if ($domain === '') {
            return null;
        }

        return 'reply+'.$ticket->id.'-'.self::token($ticket->id).'@'.$domain;
    }

    public static function enabled(): bool
    {
        return self::secret() !== '' && self::replyDomain() !== '';
    }

    public static function webhookUrl(): ?string
    {
        $secret = self::secret();

        return $secret === '' ? null : route('webhooks.inbound-email', ['secret' => $secret]);
    }

    /**
     * Read the ticket and token from a Reply-To style address.
     */
    public static function ticketFromAddress(string $address): ?Ticket
    {
        if (! preg_match('/reply\+(\d+)-([a-zA-Z0-9]+)@/', $address, $matches)) {
            return null;
        }

        $id = (int) $matches[1];

        if (! hash_equals(self::token($id), strtolower($matches[2]))) {
            return null;
        }

        return Ticket::find($id);
    }

    /**
     * Remove quoted text and old replies from an email body.
     */
    public static function cleanReply(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $kept = [];

        foreach (explode("\n", $text) as $line) {
            if (preg_match('/^\s*>/', $line)) {
                continue;
            }

            if (preg_match('/^\s*(On .+ wrote:|-----+\s*Original Message|From:\s+\S+@\S+)/i', $line)) {
                break;
            }

            $kept[] = $line;
        }

        $clean = trim(implode("\n", $kept));

        return $clean !== '' ? $clean : trim($text);
    }
}
