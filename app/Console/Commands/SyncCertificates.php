<?php

namespace App\Console\Commands;

use App\Services\CertificateInspector;
use Illuminate\Console\Command;

class SyncCertificates extends Command
{
    protected $signature = 'panel:sync-certificates';

    protected $description = 'Read the certificate files and store their issuer and expiry';

    public function handle(CertificateInspector $inspector): int
    {
        $result = $inspector->syncAll();

        $this->info($result['issued'].' of '.$result['checked'].' certificate file(s) are issued.');

        return self::SUCCESS;
    }
}
