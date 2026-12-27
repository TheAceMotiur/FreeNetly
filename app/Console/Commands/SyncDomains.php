<?php

namespace App\Console\Commands;

use App\Exceptions\IntegrationException;
use App\Support\Activity;
use App\Support\DomainSync as DomainSynchronizer;
use Illuminate\Console\Command;

class SyncDomains extends Command
{
    protected $signature = 'domains:sync';

    protected $description = 'Refresh domain expiry dates and states from ResellerClub';

    public function handle(DomainSynchronizer $sync): int
    {
        try {
            $result = $sync->sync();
        } catch (IntegrationException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($result['checked'] > 0) {
            Activity::log(
                'domains.synced',
                'Domain sync checked '.$result['checked'].' domain(s): '.$result['updated'].' updated, '.$result['failed'].' failed.',
            );
        }

        $this->info(
            'Checked '.$result['checked'].' domain(s): '
            .$result['updated'].' updated, '
            .$result['skipped'].' unchanged, '
            .$result['failed'].' failed.'
        );

        foreach (array_slice($result['errors'], 0, 10) as $error) {
            $this->warn($error);
        }

        return self::SUCCESS;
    }
}
