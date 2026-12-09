<?php

namespace App\Services;

use Symfony\Component\Process\Process;
use Throwable;

/**
 * Runs one host command without a shell and reports what happened.
 *
 * Every host action in the installer goes through this class, so a test can
 * swap it for a fake and no real package install ever runs in the test suite.
 */
class CommandRunner
{
    /**
     * @param  array<int, string>  $command
     * @param  array<string, string>  $environment
     * @return array{command: string, exit: int|null, output: string}
     */
    public function run(array $command, float $timeout = 300.0, array $environment = []): array
    {
        $line = $this->describe($command);

        try {
            $process = new Process($command, base_path(), $environment === [] ? null : $environment, null, $timeout);
            $process->run();

            return [
                'command' => $line,
                'exit' => $process->getExitCode(),
                'output' => $this->tail(trim($process->getOutput()."\n".$process->getErrorOutput())),
            ];
        } catch (Throwable $exception) {
            return ['command' => $line, 'exit' => null, 'output' => $exception->getMessage()];
        }
    }

    /**
     * Run a shell line, such as the one the panel stores for a host task.
     *
     * @return array{command: string, exit: int|null, output: string}
     */
    public function runLine(string $line, float $timeout = 300.0): array
    {
        try {
            $process = new Process(['/bin/sh', '-c', $line], base_path(), null, null, $timeout);
            $process->run();

            return [
                'command' => $line,
                'exit' => $process->getExitCode(),
                'output' => $this->tail(trim($process->getOutput()."\n".$process->getErrorOutput())),
            ];
        } catch (Throwable $exception) {
            return ['command' => $line, 'exit' => null, 'output' => $exception->getMessage()];
        }
    }

    /**
     * Start a command and return at once, so a long install does not block the
     * panel. The child keeps running after the request ends.
     *
     * @param  array<int, string>  $command
     */
    public function startDetached(array $command, string $logPath): bool
    {
        if (PHP_OS_FAMILY === 'Windows') {
            return false;
        }

        $arguments = implode(' ', array_map(
            static fn (string $argument): string => escapeshellarg($argument),
            $command,
        ));

        $script = 'nohup '.$arguments.' >> '.escapeshellarg($logPath).' 2>&1 &';

        try {
            $process = new Process(['/bin/sh', '-c', $script], base_path(), null, null, 5.0);
            $process->disableOutput();
            $process->start();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param  array<int, string>  $command
     */
    public function describe(array $command): string
    {
        return implode(' ', array_map(
            static fn (string $argument): string => preg_match('/^[\w@%+=:,.\/-]+$/', $argument) === 1
                ? $argument
                : escapeshellarg($argument),
            $command,
        ));
    }

    private function tail(string $output): string
    {
        return strlen($output) > 4000 ? '…'.substr($output, -4000) : $output;
    }
}
