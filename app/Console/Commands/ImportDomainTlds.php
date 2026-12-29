<?php

namespace App\Console\Commands;

use App\Exceptions\IntegrationException;
use App\Services\DomainTldImporter;
use App\Services\NameSiloClient;
use App\Support\Activity;
use Illuminate\Console\Command;

class ImportDomainTlds extends Command
{
    protected $signature = 'domains:import';

    protected $description = 'Import all supported domain extensions and prices from NameSilo';

    public function handle(NameSiloClient $client, DomainTldImporter $importer): int
    {
        try {
            $result = $importer->import($client);
        } catch (IntegrationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        Activity::log(
            'domains.imported',
            'Imported '.$result['imported'].' domain extension(s) from NameSilo with Polar fees and profit added.',
        );

        $this->info(
            'Imported '.$result['imported'].' domain extension(s)'
            .' ('.$result['highlights'].' homepage highlight(s), '.$result['removed'].' removed).'
        );

        return self::SUCCESS;
    }
}
