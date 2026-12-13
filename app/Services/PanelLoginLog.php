<?php

namespace App\Services;

/**
 * Writes one line for each failed panel login. fail2ban reads this file and
 * blocks the address after 5 failures in 10 minutes.
 */
class PanelLoginLog
{
    public function failed(?string $ip): void
    {
        $file = (string) config('panel.auth_log');

        if ($file === '' || $ip === null || $ip === '') {
            return;
        }

        $line = now()->format('Y-m-d H:i:s').' Failed panel login from '.$ip."\n";

        // The log is missing on a development machine. A failure to write it
        // must never stop the login page.
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }
}
