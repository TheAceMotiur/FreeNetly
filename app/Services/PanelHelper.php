<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Exception\RuntimeException as ProcessException;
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
     * Start a helper action and return the running process, so a large
     * download can be sent while the helper still writes it.
     *
     * @throws RuntimeException
     */
    public function startRaw(string ...$arguments): Process
    {
        $process = new Process(
            ['sudo', '-n', (string) config('panel.helper'), ...$arguments],
            base_path(),
            null,
            null,
            120,
        );

        try {
            $process->start();
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('The server helper did not finish in 120 seconds. The task was stopped.');
        } catch (ProcessException $exception) {
            throw new RuntimeException('The server helper cannot start: '.$exception->getMessage());
        }

        return $process;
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

        try {
            $process->run();
        } catch (ProcessTimedOutException) {
            // A stopped task must give a clear message, not a server error.
            throw new RuntimeException(
                'The server helper did not finish in '.$timeout.' seconds. The task was stopped. Try again, or check the task on the admin task page.',
            );
        } catch (ProcessException $exception) {
            throw new RuntimeException('The server helper cannot start: '.$exception->getMessage());
        }

        if (! $process->isSuccessful()) {
            $output = self::summary($process->getErrorOutput()."\n".$process->getOutput());

            throw new RuntimeException($output !== ''
                ? $output
                : 'The server helper failed with exit code '.$process->getExitCode().'.');
        }

        return $trim ? trim($process->getOutput()) : $process->getOutput();
    }

    /**
     * Helper output can hold many lines. The panel shows three short lines.
     */
    public static function summary(string $output): string
    {
        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R/', $output) ?: []),
            fn (string $line): bool => $line !== '',
        ));

        $text = implode(' ', array_slice($lines, 0, 3));

        return mb_strlen($text) > 300 ? mb_substr($text, 0, 297).'...' : $text;
    }
}
