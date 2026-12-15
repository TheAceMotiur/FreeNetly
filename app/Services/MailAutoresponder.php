<?php

namespace App\Services;

use App\Models\Mailbox;

/**
 * Writes the vacation message of a mailbox for Dovecot and the mail filter.
 */
class MailAutoresponder
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function save(Mailbox $mailbox, bool $enabled, string $subject, string $body, ?string $until): Mailbox
    {
        $mailbox->update([
            'autoresponder_enabled' => $enabled,
            'autoresponder_subject' => $subject !== '' ? $subject : 'Out of office',
            'autoresponder_body' => $body,
            'autoresponder_until' => $until ?: null,
        ]);

        $this->apply($mailbox->fresh());

        return $mailbox;
    }

    public function apply(Mailbox $mailbox): void
    {
        if (! $mailbox->autoresponder_enabled) {
            $this->helper->run('mail:autoresponder', $mailbox->email, 'off');

            return;
        }

        $text = implode("\n", [
            'subject='.str_replace(["\r", "\n"], ' ', (string) $mailbox->autoresponder_subject),
            'body='.str_replace(["\r", "\n"], ' ', (string) $mailbox->autoresponder_body),
            'until='.($mailbox->autoresponder_until?->format('Y-m-d') ?? ''),
        ]);

        $this->helper->runInput($text."\n", 'mail:autoresponder', $mailbox->email, 'on');
    }
}
