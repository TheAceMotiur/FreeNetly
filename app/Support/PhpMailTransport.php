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

        // mail() takes the subject as a separate argument and sets the
        // envelope recipients itself. Do not pass the Bcc header through.
        $subject = '';

        foreach (array_keys($headers) as $name) {
            if (strcasecmp($name, 'Subject') === 0) {
                $subject = $headers[$name];
                unset($headers[$name]);
            } elseif (strcasecmp($name, 'Bcc') === 0) {
                unset($headers[$name]);
            }
        }

        $headerLines = [];

        foreach ($headers as $name => $value) {
            $headerLines[] = $name.': '.$value;
        }

        $sender = $envelope->getSender();
        $params = $sender && $sender->getAddress() !== ''
            ? '-f'.escapeshellarg($sender->getAddress())
            : '';

        $sent = $this->deliver(
            implode(', ', $recipients),
            $subject,
            str_replace("\n", "\r\n", $body),
            implode("\r\n", $headerLines),
            $params
        );

        if (! $sent) {
            throw new TransportException(
                'PHP mail() could not send the email'.($this->lastError !== '' ? ': '.$this->lastError : '.')
            );
        }

        $this->getLogger()->debug('Email sent with the PHP mail() function.');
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
