<?php

namespace App\Console\Commands;

use App\Services\InstallerAccess;
use Illuminate\Console\Command;

class InstallerTokenCommand extends Command
{
    protected $signature = 'panel:installer-token';

    protected $description = 'Print the token used to open the panel installer from another machine';

    public function handle(InstallerAccess $access): int
    {
        $this->line($access->token());
        $this->newLine();
        $this->comment('Open /installer?token=<token> from a remote machine. Loopback access needs no token.');

        return self::SUCCESS;
    }
}
