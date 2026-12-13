<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PanelHealth extends Command
{
    protected $signature = 'panel:health';

    protected $description = 'Check the panel database, storage and cache';

    public function handle(): int
    {
        try {
            DB::select('select 1');
        } catch (Throwable $exception) {
            $this->error('The database is not reachable: '.$exception->getMessage());

            return self::FAILURE;
        }

        foreach (['storage', 'storage/framework', 'storage/logs', 'bootstrap/cache'] as $path) {
            if (! is_writable(base_path($path))) {
                $this->error('The panel cannot write to '.$path.'.');

                return self::FAILURE;
            }
        }

        if (! is_file(base_path('.env'))) {
            $this->error('The .env file is missing.');

            return self::FAILURE;
        }

        $this->info('The panel is healthy.');

        return self::SUCCESS;
    }
}
