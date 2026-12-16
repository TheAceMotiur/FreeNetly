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

    /**
     * Read the size of several databases in one helper call.
     *
     * @param  list<string>  $names
     * @return array<string, int>
     */
    public function databaseSizes(array $names): array
    {
        $names = array_values(array_unique(array_filter(array_map('strval', $names))));

        if ($names === []) {
            return [];
        }

        try {
            $data = json_decode($this->helper->run('db:sizes', ...$names), true);
        } catch (Throwable) {
            $data = null;
        }

        $sizes = [];

        foreach ($names as $name) {
            $sizes[$name] = is_array($data) ? max(0, (int) ($data[$name] ?? 0)) : 0;
        }

        return $sizes;
    }

    public function databaseBytes(string $name): int
    {
        return $this->databaseSizes([$name])[$name] ?? 0;
    }
}
