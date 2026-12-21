<?php

namespace App\Services;

use App\Models\Mailbox;
use RuntimeException;

/**
 * Makes the webmail link that signs one mailbox in. The link holds a
 * one-time code only. The helper writes the mailbox and the password to a
 * token file, and the Roundcube plugin reads the file and deletes it.
 */
class WebmailLogin
{
    /**
     * The code works for two minutes. A copied link is useless after that.
     */
    private const LIFETIME = 120;

    public function __construct(
        private readonly PanelHelper $helper,
        private readonly WebmailInstaller $installer,
    ) {}

    /**
     * Null when webmail is not installed, the mailbox is off, or the panel
     * does not know the password of the mailbox.
     *
     * @throws RuntimeException when the helper cannot save the token
     */
    public function link(Mailbox $mailbox): ?string
    {
        $base = rtrim($this->installer->url(), '/');
        $password = (string) $mailbox->webmail_password;

        if ($base === '' || $password === '' || ! $mailbox->active || $mailbox->suspended) {
            return null;
        }

        $code = bin2hex(random_bytes(24));

        // The password goes on stdin, so it is not in the process list.
        $this->helper->runInput(
            $mailbox->email."\n".$password."\n".(string) (time() + self::LIFETIME)."\n",
            'webmail:token',
            $code,
        );

        return $base.'/?_task=login&_freenetly='.rawurlencode($code);
    }
}
