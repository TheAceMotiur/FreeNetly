<?php

namespace App\Services;

use App\Models\HostingPackage;
use App\Models\User;

/**
 * A smaller package must still hold what an account already has. Without
 * this check the account stays over its limits with no way back.
 */
class PackageFit
{
    public function problem(User $account, HostingPackage $package): ?string
    {
        $checks = [
            ['websites', 'website', 'websites', $package->maxWebsites()],
            ['databases', 'MySQL database', 'MySQL databases', $package->mysql_databases],
            ['ftpAccounts', 'FTP account', 'FTP accounts', $package->ftp_accounts],
            ['parkedDomains', 'parked domain', 'parked domains', $package->parked_domains],
            ['mailboxes', 'mailbox', 'mailboxes', $package->mailboxes],
            ['mailAliases', 'mail alias', 'mail aliases', $package->mail_aliases],
        ];

        foreach ($checks as [$relation, $singular, $plural, $limit]) {
            $used = $account->{$relation}()->count();

            if ($used > $limit) {
                return 'The account already has '.$used.' '.($used === 1 ? $singular : $plural)
                    .'. The package '.$package->name.' allows '.$limit.'. Remove some first.';
            }
        }

        return null;
    }
}
