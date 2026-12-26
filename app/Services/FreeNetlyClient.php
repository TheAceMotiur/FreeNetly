<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for the FreeNetly Control Panel JSON API (v1).
 *
 * Every route lives under /api/v1 and uses "Authorization: Bearer fn_...".
 * An admin token can list every account and suspend or resume accounts.
 * The API cannot create a hosting account: the panel creates accounts from
 * the admin panel (Accounts) or with "php artisan panel:account".
 */
class FreeNetlyClient
{
    public function baseUrl(): string
    {
        return rtrim((string) config('freenetly.url'), '/');
    }

    public function token(): string
    {
        return (string) config('freenetly.token');
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && $this->token() !== '';
    }

    /**
     * All hosting accounts known to the panel (admin token needed).
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(): array
    {
        $data = $this->send('GET', '/api/v1/accounts');
        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];

        return array_values(array_filter($rows, 'is_array'));
    }

    /**
     * Find one account by its primary domain.
     *
     * @return array<string, mixed>|null
     */
    public function findAccountByDomain(string $domain): ?array
    {
        $domain = strtolower(trim($domain));

        foreach ($this->accounts() as $account) {
            if (strtolower(trim((string) ($account['domain'] ?? ''))) === $domain) {
                return $account;
            }
        }

        return null;
    }

    public function suspendAccount(int|string $accountId): string
    {
        $data = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/suspend');

        return (string) ($data['message'] ?? 'The account is suspended.');
    }

    public function resumeAccount(int|string $accountId): string
    {
        $data = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/resume');

        return (string) ($data['message'] ?? 'The account is resumed.');
    }

    /**
     * @return array<string, mixed>
     */
    private function send(string $method, string $path): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('FreeNetly is not configured. Add the panel URL and API token in the admin panel (Integrations).');
        }

        $url = $this->baseUrl().$path;

        try {
            $request = Http::acceptJson()
                ->withToken($this->token())
                ->timeout((int) config('freenetly.timeout', 15));

            $response = $method === 'GET' ? $request->get($url) : $request->post($url);
        } catch (ConnectionException $exception) {
            throw new IntegrationException('FreeNetly could not be reached: '.$exception->getMessage());
        }

        $json = null;
        try {
            $json = $response->json();
        } catch (\Throwable) {
            // Not JSON: handled below.
        }

        if (! $response->successful()) {
            $message = is_array($json) ? ($json['message'] ?? null) : null;

            throw new IntegrationException(
                'FreeNetly refused the request (HTTP '.$response->status().')'.($message ? ': '.$message : '.')
            );
        }

        if (! is_array($json)) {
            throw new IntegrationException('FreeNetly returned an unexpected response. Check that FREENETLY_URL points to the panel.');
        }

        return $json;
    }
}
