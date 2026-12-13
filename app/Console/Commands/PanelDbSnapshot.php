<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/**
 * Write a gzipped SQL dump of the panel database. The update helper uses this
 * before a migration, so a failed update can put the database back.
 */
class PanelDbSnapshot extends Command
{
    protected $signature = 'panel:db-snapshot {file}';

    protected $description = 'Write a gzipped SQL dump of the panel database';

    public function handle(): int
    {
        $file = (string) $this->argument('file');
        $config = config('database.connections.mysql');

        if (! is_string($file) || ! str_ends_with($file, '.sql.gz')) {
            $this->error('Use a file name that ends with .sql.gz.');

            return self::FAILURE;
        }

        $dir = dirname($file);

        if (! is_dir($dir) || ! is_writable($dir)) {
            $this->error('The folder '.$dir.' is not writable.');

            return self::FAILURE;
        }

        $process = new Process([
            'mysqldump',
            '--single-transaction',
            '--quick',
            '--skip-lock-tables',
            '--host='.$config['host'],
            '--port='.(string) $config['port'],
            '--user='.$config['username'],
            $config['database'],
        ], base_path(), ['MYSQL_PWD' => (string) $config['password']]);

        $process->run();

        if (! $process->isSuccessful()) {
            $this->error('The dump failed: '.trim($process->getErrorOutput()));

            return self::FAILURE;
        }

        File::put($file, gzencode($process->getOutput(), 6));

        $this->info('The database snapshot is written to '.$file.'.');

        return self::SUCCESS;
    }
}
