<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Runs actions of the root-owned helper script through sudo.
 *
 * The helper path is fixed in config/panel.php. Arguments are passed as an
 * array, so the shell is never involved.
 */
class PanelHelper
{
    /**
     * @throws RuntimeException
     */
    public function run(string ...$arguments): string
    {
        return $this->execute($arguments, 120);
    }

    /**
     * Return the exact bytes, for a file download or a text file.
     *
     * @throws RuntimeException
     */
    public function runRaw(string ...$arguments): string
    {
        return $this->execute($arguments, 120, null, false);
    }

    /**
     * Send data on stdin, for example the text of an uploaded file.
     *
     * @throws RuntimeException
     */
    public function runInput(string $input, string ...$arguments): string
    {
        return $this->execute($arguments, 120, $input);
    }

    /**
     * For package work, which can take many minutes.
     *
     * @throws RuntimeException
     */
    public function runLong(string ...$arguments): string
    {
        return $this->execute($arguments, 900);
    }

    /**
     * @param  array<int, string>  $arguments
     *
     * @throws RuntimeException
     */
    private function execute(array $arguments, int $timeout, ?string $input = null, bool $trim = true): string
    {
        $process = new Process(
            ['sudo', '-n', (string) config('panel.helper'), ...$arguments],
            // www-data must be able to enter the working directory. The current
            // directory of a CLI run can be root-only, for example /root.
            base_path(),
            null,
            $input,
            $timeout,
        );

        $process->run();

        if (! $process->isSuccessful()) {
            $output = trim($process->getErrorOutput()."\n".$process->getOutput());

            throw new RuntimeException($output !== '' ? $output : 'The server helper failed.');
        }

        return $trim ? trim($process->getOutput()) : $process->getOutput();
    }
}
