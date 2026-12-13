<?php

namespace App\Services;

use Throwable;

/**
 * The real bytes on disk for one mailbox or one database. The helper reads
 * the mail folder and asks MariaDB, because those files and tables are not
 * readable by the panel user.
 */
class StorageUsage
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function mailboxBytes(string $email): int
    {
        $parts = explode('@', strtolower($email), 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return 0;
        }

        try {
            // The helper takes the domain first, then the mailbox name.
            return max(0, (int) $this->helper->run('mail:size', $parts[1], $parts[0]));
        } catch (Throwable) {
            return 0;
        }
    }

    public function databaseBytes(string $name): int
    {
        try {
            return max(0, (int) $this->helper->run('db:size', $name));
        } catch (Throwable) {
            return 0;
        }
    }
}
