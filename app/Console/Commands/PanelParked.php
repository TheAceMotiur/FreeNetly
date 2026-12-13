<?php

namespace App\Console\Commands;

use App\Models\ParkedDomain;
use App\Services\ParkedDomains;
use Illuminate\Console\Command;
use Throwable;

class PanelParked extends Command
{
    protected $signature = 'panel:parked {action=list : list or delete} {domain? : Parked domain name}';

    protected $description = 'List or remove parked domains from the command line';

    public function handle(ParkedDomains $parked): int
    {
        $action = (string) $this->argument('action');

        if ($action === 'list') {
            $rows = ParkedDomain::with('website')->orderBy('domain')->get()
                ->map(fn (ParkedDomain $item) => [$item->domain, $item->website?->domain]);

            if ($rows->isEmpty()) {
                $this->info('No parked domains.');

                return self::SUCCESS;
            }

            $this->table(['Domain', 'Site'], $rows->all());

            return self::SUCCESS;
        }

        if ($action !== 'delete') {
            $this->error('Use list or delete.');

            return self::FAILURE;
        }

        $domain = (string) $this->argument('domain');
        $item = ParkedDomain::where('domain', $domain)->first();

        if ($item === null) {
            $this->error('There is no parked domain '.$domain.'.');

            return self::FAILURE;
        }

        try {
            $parked->unpark($item);
        } catch (Throwable $exception) {
            $this->error('The parked domain could not be removed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $this->info('The parked domain '.$domain.' is removed.');

        return self::SUCCESS;
    }
}
