<?php

namespace App\Support;

use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Sends mail with the PHP mail() function of the server.
 *
 * No SMTP server details are needed. The transport takes the finished
 * Symfony email, splits it into headers and body, then hands it to mail().
 *
 * mail() adds its own To: header from the first argument. So the transport
 * sends the To value there and leaves the To header out of the extra headers.
 */
class PhpMailTransport extends AbstractTransport
{
    protected string $lastError = '';

    public function __toString(): string
    {
        return 'phpmail://';
    }

    protected function doSend(SentMessage $message): void
    {
        $envelope = $message->getEnvelope();
        $recipients = array_values(array_filter(array_map(
            fn ($address) => $address->getAddress(),
            $envelope->getRecipients()
        )));

        if ($recipients === []) {
            throw new TransportException('The email has no recipient.');
        }

        $raw = str_replace(["\r\n", "\r"], "\n", $message->toString());
        $parts = explode("\n\n", $raw, 2);
        $headerBlock = $parts[0];
        $body = $parts[1] ?? '';

        // Read the headers and join folded lines back together.
        $headers = [];
        $last = null;

        foreach (explode("\n", $headerBlock) as $line) {
            if ($line === '') {
                continue;
            }

            if (($line[0] === ' ' || $line[0] === "\t") && $last !== null) {
                $headers[$last] .= "\n".$line;
                continue;
            }

            $pair = explode(':', $line, 2);

            if (count($pair) !== 2) {
                continue;
            }

            $last = trim($pair[0]);
            $headers[$last] = trim($pair[1]);
        }

        // Read the special headers. mail() sets To and Subject itself.
        $toHeader = '';
        $ccHeader = '';
        $subject = '';
        $extra = [];

        foreach ($headers as $name => $value) {
            $lower = strtolower($name);

            if ($lower === 'to') {
                $toHeader = $this->unfold($value);
            } elseif ($lower === 'cc') {
                $ccHeader = $this->unfold($value);
                $extra[] = $name.': '.$value;
            } elseif ($lower === 'subject') {
                $subject = $this->unfold($value);
            } elseif ($lower === 'bcc') {
                // Bcc addresses are added again below from the envelope.
                continue;
            } else {
                $extra[] = $name.': '.$value;
            }
        }

        if ($toHeader === '') {
            $toHeader = implode(', ', $recipients);
        }

        // Any envelope recipient that is not in the To or Cc header is a Bcc.
        // Add a Bcc header so sendmail -t also delivers to those addresses.
        $visible = strtolower($toHeader.', '.$ccHeader);
        $hidden = array_values(array_filter($recipients, fn ($address) => ! str_contains($visible, strtolower($address))));

        if ($hidden !== []) {
            $extra[] = 'Bcc: '.implode(', ', $hidden);
        }

        $sender = $envelope->getSender();
        $params = $sender && $sender->getAddress() !== ''
            ? '-f'.escapeshellarg($sender->getAddress())
            : '';

        $headersText = implode("\r\n", $extra);
        $bodyText = str_replace("\n", "\r\n", $body);

        $sent = $this->deliver($toHeader, $subject, $bodyText, $headersText, $params);

        // Some hosts block the -f flag. Try once more without it.
        if (! $sent && $params !== '') {
            $firstError = $this->lastError;
            $sent = $this->deliver($toHeader, $subject, $bodyText, $headersText, '');

            if (! $sent) {
                $this->lastError = trim($firstError.' / '.$this->lastError, ' /');
            }
        }

        if (! $sent) {
            throw new TransportException(
                'PHP mail() could not send the email'.($this->lastError !== '' ? ': '.$this->lastError : '.')
            );
        }

        $this->getLogger()->debug('Email sent with the PHP mail() function.');
    }

    /**
     * Join folded header lines into one line.
     */
    private function unfold(string $value): string
    {
        return trim((string) preg_replace('/\r?\n[ \t]+/', ' ', $value));
    }

    /**
     * Call the PHP mail() function. Kept separate so tests can replace it.
     */
    protected function deliver(string $to, string $subject, string $body, string $headers, string $params = ''): bool
    {
        if (! function_exists('mail')) {
            $this->lastError = 'The PHP mail() function is not available on this server.';

            return false;
        }

        $this->lastError = '';
        $error = null;

        set_error_handler(function (int $severity, string $message) use (&$error): bool {
            $error = $message;

            return true;
        });

        try {
            $sent = $params !== ''
                ? mail($to, $subject, $body, $headers, $params)
                : mail($to, $subject, $body, $headers);
        } finally {
            restore_error_handler();
        }

        if (! $sent) {
            $this->lastError = $error ?: 'The mail function returned false.';
        }

        return (bool) $sent;
    }
}
