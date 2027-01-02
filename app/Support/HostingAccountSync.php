<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Models\Server;
use App\Services\FreeNetlyClient;

/**
 * Refresh the saved panel usernames from the panel account list. The panel
 * stays the source of truth: this only updates the FreeNetly record, so no
 * panel login changes. Each server is read with its own connection.
 */
class HostingAccountSync
{
    /**
     * @return array{checked: int, updated: int}
     */
    public static function usernames(FreeNetlyClient $freenetly, ?int $userId = null): array
    {
        $result = ['checked' => 0, 'updated' => 0];

        $panels = [['server_id' => null, 'client' => $freenetly]];

        foreach (Server::where('is_active', true)->orderBy('id')->get() as $server) {
            $panels[] = ['server_id' => (int) $server->id, 'client' => FreeNetlyClient::forServer($server)];
        }

        foreach ($panels as $panel) {
            if (! $panel['client']->configured()) {
                continue;
            }

            try {
                $rows = $panel['client']->accounts();
            } catch (IntegrationException) {
                continue;
            }

            $records = HostingAccount::when($userId !== null, fn ($query) => $query->where('user_id', $userId))
                ->when($panel['server_id'] === null, fn ($query) => $query->whereNull('server_id'), fn ($query) => $query->where('server_id', $panel['server_id']))
                ->get();

            if ($records->isEmpty()) {
                continue;
            }

            $byRemote = [];
            $byDomain = [];

            foreach ($records as $record) {
                $remoteId = trim((string) $record->remote_id);

                if ($remoteId !== '') {
                    $byRemote[$remoteId] = $record;
                }

                $domain = strtolower(trim((string) $record->domain));

                if ($domain !== '') {
                    $byDomain[$domain] = $record;
                }
            }

            foreach ($rows as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $remoteId = trim((string) ($row['id'] ?? ''));
                $domain = strtolower(trim((string) ($row['domain'] ?? '')));
                $username = trim((string) ($row['username'] ?? $row['name'] ?? ''));

                if ($username === '') {
                    continue;
                }

                $record = $remoteId !== '' && isset($byRemote[$remoteId])
                    ? $byRemote[$remoteId]
                    : ($domain !== '' && isset($byDomain[$domain]) ? $byDomain[$domain] : null);

                if ($record === null) {
                    continue;
                }

                $result['checked']++;

                if ((string) $record->username !== $username) {
                    $record->forceFill([
                        'username' => $username,
                        'last_synced_at' => now(),
                    ])->save();

                    $result['updated']++;
                }
            }
        }

        return $result;
    }
}
