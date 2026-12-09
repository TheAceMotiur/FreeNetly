<?php

namespace App\Services;

use App\Enums\HostingStack;

final class PackageCatalog
{
    public function __construct(private readonly ServiceProbe $probe) {}

    /**
     * @return array<string, mixed>
     */
    public function stack(): array
    {
        $stack = HostingStack::options()[0];
        $stack['components'] = array_map(
            fn (array $component): array => $this->component($component),
            $stack['components'],
        );

        return $stack;
    }

    /**
     * @param  array<string, mixed>  $component
     * @return array<string, mixed>
     */
    private function component(array $component): array
    {
        /** @var array<int, string> $binaries */
        $binaries = $component['binaries'] ?? [];
        $path = $this->probe->detect($component);

        $component['path'] = $path;
        $component['detected'] = $binaries === [] ? null : $this->probe->version($binaries);
        $component['installed'] = $path !== null;

        return $component;
    }
}
