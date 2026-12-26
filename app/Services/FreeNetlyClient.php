<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Client for the hosting control panel.
 *
 * Two modes are supported:
 *
 * 1. WHM / cPanel (recommended): set the panel URL (https://host:2087), the
 *    WHM username and either a WHM API token or the WHM password. The client
 *    uses the WHM API 1 (json-api) functions listaccts, suspendacct and
 *    unsuspendacct.
 *
 * 2. Legacy FreeNetly JSON API (v1): only an API token is set. Every route
 *    lives under /api/v1 and uses "Authorization: Bearer fn_...".
 */
class FreeNetlyClient
{
    /**
     * True when WHM is not available on this server and the client switched
     * to the legacy FreeNetly API (/api/v1) for this request.
     */
    private bool $legacyFallback = false;

    public function baseUrl(): string
    {
        return rtrim((string) config('freenetly.url'), '/');
    }

    public function username(): string
    {
        return trim((string) config('freenetly.username'));
    }

    public function password(): string
    {
        return (string) config('freenetly.password');
    }

    public function token(): string
    {
        return trim((string) config('freenetly.token'));
    }

    public function insecure(): bool
    {
        return filter_var(config('freenetly.insecure', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function usesWhm(): bool
    {
        return $this->username() !== '' && ($this->token() !== '' || $this->password() !== '');
    }

    public function usesLegacyApi(): bool
    {
        return ! $this->usesWhm() && $this->token() !== '';
    }

    public function configured(): bool
    {
        return $this->baseUrl() !== '' && ($this->usesWhm() || $this->usesLegacyApi());
    }

    public function modeLabel(): string
    {
        if ($this->legacyFallback) {
            return 'FreeNetly API';
        }

        return $this->usesWhm() ? 'WHM API' : ($this->usesLegacyApi() ? 'FreeNetly API' : 'Not set');
    }

    /**
     * All hosting accounts known to the panel.
     *
     * @return list<array<string, mixed>>
     */
    public function accounts(): array
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $data = $this->whm('listaccts');
                $rows = $data['data']['acct'] ?? [];

                if (! is_array($rows)) {
                    return [];
                }

                return array_values(array_map(
                    fn (array $row) => $this->normalizeWhmAccount($row),
                    array_filter($rows, 'is_array')
                ));
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        return $this->legacyAccounts();
    }

    /**
     * Accounts from the legacy FreeNetly JSON API (/api/v1/accounts).
     *
     * @return list<array<string, mixed>>
     */
    public function legacyAccounts(): array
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

    /**
     * Build a login link for an account on the panel's default hostname.
     *
     * WHM answers with a one-time session URL (auto login). The FreeNetly
     * panel API makes a one-time link with POST
     * /api/v1/accounts/{account}/login-link (user panel or webmail). When
     * that route is missing, the normal login pages are returned.
     *
     * @return array{url: string, auto: bool}
     */
    public function loginUrl(string $username, string $service = 'cpanel', int|string|null $accountId = null): array
    {
        $username = trim($username);

        if ($username === '') {
            throw new IntegrationException('This hosting account has no panel username.');
        }

        $isWebmail = $service === 'webmail';
        $whmService = $isWebmail ? 'webmaild' : 'cpaneld';
        $port = $isWebmail ? 2096 : 2083;

        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $data = $this->whm('create_user_session', [
                    'user' => $username,
                    'service' => $whmService,
                ]);

                $url = $data['data']['url'] ?? null;

                if (is_string($url) && $url !== '') {
                    return ['url' => $this->checkedLoginUrl($url), 'auto' => true];
                }

                $session = $data['data']['session'] ?? null;
                $token = (string) ($data['data']['cp_security_token'] ?? '');

                if (is_string($session) && $session !== '') {
                    $host = $this->defaultHostname();

                    return [
                        'url' => 'https://'.$host.':'.$port.rtrim($token, '/').'/login/?session='.rawurlencode($session),
                        'auto' => true,
                    ];
                }

                throw new IntegrationException('The panel did not return a login link.');
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $host = $this->defaultHostname();

        if ($host === '') {
            throw new IntegrationException('The panel hostname is not known. Check the panel URL in Integrations.');
        }

        // FreeNetly panel API: ask for a one-time login link. Older panels
        // answer 404: then open the normal login page below.
        try {
            $data = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) ($accountId ?? $username)).'/login-link', [
                'service' => $isWebmail ? 'webmail' : 'panel',
            ]);

            $url = $data['data']['url'] ?? $data['url'] ?? null;

            if (is_string($url) && $url !== '') {
                return ['url' => $this->checkedLoginUrl($url), 'auto' => true];
            }
        } catch (IntegrationException $exception) {
            if (! str_contains($exception->getMessage(), 'HTTP 404')) {
                throw $exception;
            }
        }

        // FreeNetly panel: the user panel is on port 2083 and webmail is
        // Roundcube at /webmail on the panel host.
        $url = $isWebmail ? 'https://'.$host.'/webmail' : 'https://'.$host.':2083';

        return ['url' => $url, 'auto' => false];
    }

    /**
     * The server's default hostname: WHM's own hostname when WHM answers,
     * otherwise the host part of the saved panel URL.
     */
    public function defaultHostname(): string
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $data = $this->whm('get_server_information');
                $host = trim((string) ($data['data']['hostname'] ?? ''));

                if ($host !== '') {
                    return $host;
                }
            } catch (IntegrationException) {
                // Fall back to the saved panel URL below.
            }
        }

        $host = parse_url($this->baseUrl(), PHP_URL_HOST);

        return is_string($host) ? $host : '';
    }

    private function checkedLoginUrl(string $url): string
    {
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if ($scheme !== 'https' && $scheme !== 'http') {
            throw new IntegrationException('The panel returned an invalid login link.');
        }

        return $url;
    }

    public function suspendAccount(int|string $accountId): string
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $this->whm('suspendacct', [
                    'user' => (string) $accountId,
                    'reason' => 'Suspended from the OneNetly admin panel',
                ]);

                return 'Hosting account '.$accountId.' is suspended on the WHM panel.';
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $data = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/suspend');

        return (string) ($data['message'] ?? 'The account is suspended.');
    }

    public function resumeAccount(int|string $accountId): string
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $this->whm('unsuspendacct', ['user' => (string) $accountId]);

                return 'Hosting account '.$accountId.' is resumed on the WHM panel.';
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $data = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/resume');

        return (string) ($data['message'] ?? 'The account is resumed.');
    }

    /**
     * Fall back to the FreeNetly API only when WHM answers 404 and a panel
     * token is saved. A wrong WHM login (401, 403, refused login) still fails.
     */
    private function canFallbackToLegacy(IntegrationException $exception): bool
    {
        return $this->token() !== '' && str_contains($exception->getMessage(), 'HTTP 404');
    }

    /**
     * Map a WHM listaccts row to the account shape used by OneNetly.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function normalizeWhmAccount(array $row): array
    {
        $suspended = filter_var($row['suspended'] ?? false, FILTER_VALIDATE_BOOLEAN);
        $startedAt = null;

        if (! empty($row['unix_startdate']) && is_numeric($row['unix_startdate'])) {
            $startedAt = Carbon::createFromTimestamp((int) $row['unix_startdate']);
        } elseif (! empty($row['startdate'])) {
            try {
                $startedAt = Carbon::parse((string) $row['startdate']);
            } catch (\Throwable) {
                $startedAt = null;
            }
        }

        return [
            'id' => (string) ($row['user'] ?? ''),
            'domain' => (string) ($row['domain'] ?? ''),
            'name' => (string) ($row['user'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'package' => (string) ($row['plan'] ?? $row['package'] ?? ''),
            'suspended_at' => $suspended ? 'suspended' : null,
            'suspend_reason' => $suspended ? (string) ($row['suspendreason'] ?? '') : null,
            'ip' => (string) ($row['ip'] ?? ''),
            'theme' => (string) ($row['theme'] ?? ''),
            'disk_used' => (string) ($row['diskused'] ?? ''),
            'disk_limit' => (string) ($row['disklimit'] ?? ''),
            'owner' => (string) ($row['owner'] ?? ''),
            'started_at' => $startedAt?->toDateTimeString(),
        ];
    }

    /**
     * Call a WHM API 1 function through the json-api endpoint.
     *
     * @param  array<string, string>  $params
     * @return array<string, mixed>
     */
    private function whm(string $function, array $params = []): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('The panel is not configured. Add the panel URL, WHM username and WHM password or API token in the admin panel (Integrations).');
        }

        $url = $this->baseUrl().'/json-api/'.$function.'?api.version=1';

        if ($params !== []) {
            $url .= '&'.http_build_query($params);
        }

        $request = $this->http();

        if ($this->token() !== '') {
            $request = $request->withHeaders([
                'Authorization' => 'whm '.$this->username().':'.$this->token(),
            ]);
        } else {
            $request = $request->withBasicAuth($this->username(), $this->password());
        }

        try {
            $response = $request->get($url);
        } catch (ConnectionException $exception) {
            throw new IntegrationException($this->connectionMessage($exception));
        }

        $json = null;
        try {
            $json = $response->json();
        } catch (\Throwable) {
            // Not JSON: handled below.
        }

        if (! $response->successful()) {
            $reason = is_array($json) ? ($json['metadata']['reason'] ?? $json['message'] ?? null) : null;

            throw new IntegrationException(
                'The panel refused the request (HTTP '.$response->status().')'.($reason ? ': '.(is_string($reason) ? $reason : json_encode($reason)) : '.')
                .' Check the WHM username, password or API token.'
            );
        }

        if (is_array($json) && isset($json['metadata']['result']) && (string) $json['metadata']['result'] !== '1') {
            $reason = $json['metadata']['reason'] ?? 'The panel refused the request.';

            throw new IntegrationException('The panel refused '.$function.': '.(is_string($reason) ? $reason : json_encode($reason)));
        }

        if (! is_array($json)) {
            throw new IntegrationException('The panel returned an unexpected response. Check that the URL points to WHM (port 2087).');
        }

        return $json;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('The panel is not configured. Add the panel URL, WHM username and WHM password or API token in the admin panel (Integrations).');
        }

        $url = $this->baseUrl().$path;

        try {
            $request = $this->http()->withToken($this->token());

            $response = $method === 'GET' ? $request->get($url) : $request->post($url, $data);
        } catch (ConnectionException $exception) {
            throw new IntegrationException($this->connectionMessage($exception));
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
                'The panel refused the request (HTTP '.$response->status().')'.($message ? ': '.$message : '.')
            );
        }

        if (! is_array($json)) {
            throw new IntegrationException('The panel returned an unexpected response. Check the panel URL.');
        }

        return $json;
    }

    private function http(): PendingRequest
    {
        $request = Http::acceptJson()->timeout((int) config('freenetly.timeout', 15));

        if ($this->insecure()) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    private function connectionMessage(ConnectionException $exception): string
    {
        $message = 'The panel could not be reached: '.$exception->getMessage();

        if (stripos($message, 'certificate') !== false || str_contains($message, 'cURL error 60')) {
            $message .= ' If the panel uses a self-signed certificate, tick "Allow self-signed certificate" in the form below and save again.';
        }

        return $message;
    }
}
