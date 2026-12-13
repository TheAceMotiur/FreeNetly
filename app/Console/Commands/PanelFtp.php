<?php

namespace App\Console\Commands;

use App\Models\FtpAccount;
use App\Services\FtpAccounts;
use App\Services\PanelHelper;
use Illuminate\Console\Command;
use Throwable;

class PanelFtp extends Command
{
    protected $signature = 'panel:ftp {action=list : list or delete} {name? : FTP login name}';

    protected $description = 'List or remove FTP accounts from the command line';

    public function handle(PanelHelper $helper, FtpAccounts $accounts): int
    {
        $action = (string) $this->argument('action');

        if ($action === 'list') {
            $rows = FtpAccount::with('website')->orderBy('username')->get()
                ->map(fn (FtpAccount $ftp) => [$ftp->username, $ftp->website?->domain, $ftp->created_at?->toDateTimeString()]);

            if ($rows->isEmpty()) {
                $this->info('No FTP accounts.');

                return self::SUCCESS;
            }

            $this->table(['Login', 'Site', 'Created'], $rows->all());

            return self::SUCCESS;
        }

        if ($action !== 'delete') {
            $this->error('Use list or delete.');

            return self::FAILURE;
        }

        $name = (string) $this->argument('name');
        $ftp = FtpAccount::where('username', $name)->first();

        if ($ftp === null) {
            $this->error('There is no FTP account '.$name.'.');

            return self::FAILURE;
        }

        try {
            $accounts->delete($ftp);
        } catch (Throwable $exception) {
            $this->error('The FTP account could not be removed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('The FTP account '.$name.' is removed.');

        return self::SUCCESS;
    }
}
