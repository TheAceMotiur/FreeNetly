<?php

namespace App\Console\Commands;

use App\Services\CertificateInspector;
use App\Services\HostTaskService;
use App\Services\SslService;
use Illuminate\Console\Command;

class RenewCertificates extends Command
{
    protected $signature = 'panel:renew-certificates';

    protected $description = 'Queue a renewal for every certificate that expires inside the renewal window';

    public function handle(SslService $ssl, CertificateInspector $inspector, HostTaskService $tasks): int
    {
        $synced = $inspector->syncAll();
        $this->line($synced['issued'].' of '.$synced['checked'].' certificate(s) read from the host.');

        $due = $ssl->due();

        foreach ($due as $website) {
            if ($tasks->hasPending($website, 'ssl')) {
                continue;
            }

            $ssl->renew($website);
            $this->line('  Queued a renewal for '.$website->domain.'.');
        }

        $this->info($due->count().' certificate(s) queued.');

        return self::SUCCESS;
    }
}
