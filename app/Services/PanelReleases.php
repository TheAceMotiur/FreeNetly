<?php

namespace App\Services;

/**
 * The copies the update action made before it changed the panel. One of them
 * can be put back when a new version has a problem.
 */
class PanelReleases
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return list<array{name: string, when: string, size: int, database: bool}>
     */
    public function list(): array
    {
        $data = json_decode($this->helper->run('panel:releases'), true);

        if (! is_array($data)) {
            return [];
        }

        $releases = [];

        foreach ($data as $row) {
            if (! is_array($row) || empty($row['name'])) {
                continue;
            }

            $releases[] = [
                'name' => (string) $row['name'],
                'when' => (string) ($row['when'] ?? ''),
                'size' => (int) ($row['size'] ?? 0),
                'database' => (bool) ($row['database'] ?? false),
            ];
        }

        return $releases;
    }

    public function rollback(string $name): string
    {
        return $this->helper->runLong('panel:rollback', $name);
    }
}
