<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Put the panel database back from a panel:db-snapshot file. The update helper
 * calls this when a migration or the health check fails.
 */
class PanelDbRestore extends Command
{
    protected $signature = 'panel:db-restore {file}';

    protected $description = 'Restore the panel database from a gzipped SQL dump';

    public function handle(): int
    {
        $file = (string) $this->argument('file');

        if (! is_file($file) || ! is_readable($file)) {
            $this->error('The snapshot file is missing.');

            return self::FAILURE;
        }

        $sql = gzdecode((string) File::get($file));

        if ($sql === false || trim($sql) === '') {
            $this->error('The snapshot file is not a gzipped SQL dump.');

            return self::FAILURE;
        }

        $config = config('database.connections.mysql');

        $process = new Process([
            'mysql',
            '--host='.$config['host'],
            '--port='.(string) $config['port'],
            '--user='.$config['username'],
            $config['database'],
        ], base_path(), ['MYSQL_PWD' => (string) $config['password']], $sql);

        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('The restore failed: '.trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        $this->info('The database is restored.');

        return self::SUCCESS;
    }
}
