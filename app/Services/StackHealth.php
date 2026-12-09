<?php

namespace App\Services;

use App\Models\ServerStack;

final class StackHealth
{
    public function __construct(
        private readonly ServiceProbe $probe,
        private readonly StackManager $stacks,
    ) {}

    /**
     * @return array{components: array<int, array<string, mixed>>, running: int, total: int, checkedAt: string|null}
     */
    public function report(): array
    {
        $record = $this->stacks->installed();

        if ($record === null) {
            return ['components' => [], 'running' => 0, 'total' => 0, 'checkedAt' => null];
        }

        $rows = [];

        foreach ($record->components as $key => $component) {
            $rows[] = $this->row($record, $key, $component);
        }

        return [
            'components' => $rows,
            'running' => count(array_filter($rows, static fn (array $row): bool => $row['status'] === 'running')),
            'total' => count($rows),
            'checkedAt' => now()->format('M j, Y g:i A'),
        ];
    }

    /**
     * @param  array{label: string, version: string, expected?: string}  $component
     * @return array<string, mixed>
     */
    private function row(ServerStack $record, string $key, array $component): array
    {
        /** @var array<string, mixed> $definition */
        $definition = config('panel.stack.components.'.$key, []);
        /** @var array<int, string> $binaries */
        $binaries = $definition['binaries'] ?? [];
        /** @var int|null $port */
        $port = $definition['port'] ?? null;

        $path = $this->probe->detect($definition);
        $detected = $binaries === [] ? null : $this->probe->version($binaries);
        $listening = $port === null ? null : $this->probe->portOpen($port);
        $expected = $this->numericVersion((string) ($component['expected'] ?? $component['version']));
        $drift = $detected !== null
            && $expected !== null
            && ! str_starts_with($expected, $detected)
            && ! str_starts_with($detected, $expected);

        $status = 'unverified';

        if ($path === null) {
            $status = 'missing';
        } elseif ($port !== null && $listening === false) {
            $status = 'stopped';
        } elseif ($port !== null) {
            $status = 'running';
        } else {
            $status = 'installed';
        }

        return [
            'key' => $key,
            'label' => $component['label'],
            'version' => $component['version'],
            'detected' => $detected,
            'expected' => $expected,
            'path' => $path,
            'port' => $port,
            'listening' => $listening,
            'drift' => $drift,
            'status' => $status,
        ];
    }

    private function numericVersion(string $label): ?string
    {
        return preg_match('/\d+\.\d+(?:\.\d+)?/', $label, $matches) === 1 ? $matches[0] : null;
    }
}
