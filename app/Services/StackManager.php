<?php

namespace App\Services;

use App\Enums\DatabaseEngine;
use App\Enums\FtpProtocol;
use App\Enums\HostingStack;
use App\Enums\WebServerEngine;
use App\Models\ServerStack;
use App\Models\StackInstall;

final class StackManager
{
    public function __construct(
        private readonly ServiceProbe $probe,
        private readonly HostExecutor $host,
    ) {}

    public function installed(): ?ServerStack
    {
        return ServerStack::query()->latest('id')->first();
    }

    public function stack(): ?HostingStack
    {
        return $this->installed()?->stack;
    }

    public function engine(): ?WebServerEngine
    {
        return $this->installed() === null ? null : WebServerEngine::Hybrid;
    }

    /**
     * Every website runs on the hybrid front/back pair, so there is no engine
     * choice left to make in the panel.
     *
     * @return array<int, array<string, mixed>>
     */
    public function engines(): array
    {
        return array_values(array_filter(
            WebServerEngine::options(),
            static fn (array $option): bool => $option['value'] === WebServerEngine::Hybrid->value,
        ));
    }

    /**
     * @return array<int, string>
     */
    public function engineValues(): array
    {
        return [WebServerEngine::Hybrid->value];
    }

    public function hasComponent(string $key): bool
    {
        return $this->installed() !== null
            && array_key_exists($key, HostingStack::Hybrid->componentCatalogue());
    }

    /**
     * @return array<string, bool>
     */
    public function available(): array
    {
        $available = [];

        foreach (array_keys(HostingStack::Hybrid->componentCatalogue()) as $key) {
            $available[$key] = $this->hasComponent((string) $key);
        }

        return $available;
    }

    public function componentVersion(string $key): ?string
    {
        $installed = $this->installed()?->components[$key]['version'] ?? null;

        if ($installed !== null) {
            return $installed;
        }

        $configured = HostingStack::Hybrid->componentCatalogue()[$key]['version'] ?? null;

        return $configured === null ? null : (string) $configured;
    }

    /**
     * @return array<int, string>
     */
    public function phpVersions(): array
    {
        $installed = array_values(array_filter($this->installed()?->php_versions ?? []));

        if ($installed !== []) {
            return $installed;
        }

        return [$this->runtimeVersion()];
    }

    public function runtimeVersion(): string
    {
        $version = trim(str_ireplace('php', '', (string) $this->componentVersion('php')));

        return $version === '' ? '8.4' : $version;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function databaseEngines(): array
    {
        $engine = $this->databaseEngine();

        return array_values(array_filter(
            DatabaseEngine::options(),
            static fn (array $option): bool => $option['value'] === $engine->value,
        ));
    }

    /**
     * Ask the host which database server it really runs instead of guessing
     * from a version string.
     */
    public function databaseEngine(): DatabaseEngine
    {
        if ($this->probe->path(['mariadbd', 'mariadb']) !== null) {
            return DatabaseEngine::Mariadb;
        }

        return DatabaseEngine::Mysql;
    }

    /**
     * @return array<int, string>
     */
    public function databaseEngineValues(): array
    {
        return [$this->databaseEngine()->value];
    }

    /**
     * SFTP needs an SSH server on the host; FTP and FTPS come with the stack.
     *
     * @return array<int, array<string, mixed>>
     */
    public function ftpProtocols(): array
    {
        $allowed = [FtpProtocol::Ftp->value, FtpProtocol::Ftps->value];

        if ($this->probe->path(['sshd', 'ssh']) !== null) {
            $allowed[] = FtpProtocol::Sftp->value;
        }

        return array_values(array_filter(
            FtpProtocol::options(),
            static fn (array $option): bool => in_array($option['value'], $allowed, true),
        ));
    }

    /**
     * @return array<int, string>
     */
    public function ftpProtocolValues(): array
    {
        return array_map(static fn (array $option): string => (string) $option['value'], $this->ftpProtocols());
    }

    public function canManageHost(): bool
    {
        return $this->host->canManageHost();
    }

    /**
     * @return array{record: ServerStack|null, converted: int, realigned: int, install: StackInstall}
     */
    public function install(): array
    {
        $install = app(StackInstaller::class)->start();

        return [
            'record' => $this->installed(),
            'converted' => $install->converted,
            'realigned' => $install->realigned,
            'install' => $install,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(): array
    {
        $record = $this->installed();
        $stack = $record?->stack;

        return [
            'installed' => $record !== null,
            'stack' => $stack?->value,
            'label' => $stack?->label(),
            'tagline' => $stack?->tagline(),
            'description' => $stack?->description(),
            'engine' => $stack?->webServer()->value,
            'engineLabel' => $stack?->webServer()->label(),
            'method' => $record?->method,
            'methodLabel' => $record === null ? null : ucfirst($record->method),
            'installedAt' => $record?->installed_at?->format('M j, Y g:i A'),
            'hostActions' => $this->canManageHost(),
            'components' => collect($record?->components ?? [])
                ->map(static fn (array $component, string $key): array => [
                    'key' => $key,
                    'label' => $component['label'],
                    'version' => $component['version'],
                    'expected' => $component['expected'] ?? null,
                ])
                ->values()
                ->all(),
            'available' => $this->available(),
            'phpVersions' => $this->phpVersions(),
            'databaseEngine' => $this->databaseEngine()->value,
            'databaseEngines' => $this->databaseEngineValues(),
            'ftpProtocols' => $this->ftpProtocolValues(),
            'features' => HostingStack::Hybrid->features(),
        ];
    }
}
