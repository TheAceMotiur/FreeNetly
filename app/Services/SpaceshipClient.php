<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Support\Settings;
use Illuminate\Support\Facades\Http;

/**
 * Small client for the Spaceship registrar API (DNS records only).
 * Auth: X-Api-Key and X-Api-Secret headers from the Spaceship API Manager.
 * The key needs the "dnsrecords:write" permission.
 */
class SpaceshipClient
{
    public function apiKey(): string
    {
        return trim((string) Settings::get('spaceship_api_key', ''));
    }

    public function apiSecret(): string
    {
        return trim((string) Settings::get('spaceship_api_secret', ''));
    }

    public function configured(): bool
    {
        return $this->apiKey() !== '' && $this->apiSecret() !== '';
    }

    /**
     * Add or update the wildcard record for a base domain: type A, host *,
     * value = hosting server IP. Spaceship's save call updates a matching
     * record, so the same call can be made more than once.
     */
    public function addWildcardA(string $base, string $ip): string
    {
        $base = strtolower(trim($base));

        if (! $this->configured()) {
            return 'Add the Spaceship API key and secret first. The key needs the dnsrecords:write permission.';
        }

        if (! filter_var($ip, FILTER_VALIDATE_IP)) {
            throw new IntegrationException('No valid hosting server IP is saved. Add it above first.');
        }

        try {
            $response = Http::timeout(20)
                ->withHeaders([
                    'X-Api-Key' => $this->apiKey(),
                    'X-Api-Secret' => $this->apiSecret(),
                    'Accept' => 'application/json',
                ])
                ->put('https://spaceship.dev/api/v1/dns/records/'.rawurlencode($base), [
                    'force' => false,
                    'items' => [[
                        'type' => 'A',
                        'name' => '*',
                        'address' => $ip,
                        'ttl' => 3600,
                    ]],
                ]);
        } catch (\Throwable $exception) {
            throw new IntegrationException('Spaceship could not be reached: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            $message = $response->json('detail') ?? $response->json('message') ?? $response->json('title') ?? '';

            throw new IntegrationException(
                'Spaceship refused the DNS record for '.$base.' (HTTP '.$response->status().')'
                .(is_string($message) && $message !== '' ? ': '.$message : '.')
                .' Check the API key, its dnsrecords:write permission, and that '.$base.' uses Spaceship DNS.'
            );
        }

        return 'Wildcard A record * -> '.$ip.' is saved for '.$base.'.';
    }
}
