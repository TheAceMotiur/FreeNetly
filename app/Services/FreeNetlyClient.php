<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use GuzzleHttp\Cookie\CookieJar;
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

    /**
     * Connection details of a server row (Admin -> Servers). When this is
     * null, the client uses the default panel saved in Integrations.
     *
     * @var array{url: string, username: string, password: string, token: string, insecure: bool}|null
     */
    private ?array $override = null;

    /**
     * Server row id this client talks to, or null for the default panel.
     */
    private ?int $serverId = null;

    /**
     * A client that talks to one server from Admin -> Servers.
     */
    public static function forServer(\App\Models\Server $server): self
    {
        $client = new self();
        $client->override = [
            'url' => rtrim(trim((string) $server->base_url), '/'),
            'username' => trim((string) ($server->username ?? '')),
            'password' => (string) ($server->password ?? ''),
            'token' => trim((string) ($server->token ?? '')),
            'insecure' => (bool) $server->insecure,
        ];
        $client->serverId = (int) $server->id;

        return $client;
    }

    /**
     * A client for the server that holds a hosting account. Accounts without
     * a server use the default panel from Integrations.
     */
    public static function forAccount(\App\Models\HostingAccount $account): self
    {
        if ($account->server_id) {
            $server = $account->relationLoaded('server') ? $account->server : \App\Models\Server::find($account->server_id);

            if ($server) {
                return self::forServer($server);
            }
        }

        return app(self::class);
    }

    public function serverId(): ?int
    {
        return $this->serverId;
    }

    public function baseUrl(): string
    {
        return rtrim((string) ($this->override['url'] ?? config('freenetly.url')), '/');
    }

    public function username(): string
    {
        return trim((string) ($this->override['username'] ?? config('freenetly.username')));
    }

    public function password(): string
    {
        return (string) ($this->override['password'] ?? config('freenetly.password'));
    }

    public function token(): string
    {
        return trim((string) ($this->override['token'] ?? config('freenetly.token')));
    }

    public function insecure(): bool
    {
        return filter_var($this->override['insecure'] ?? config('freenetly.insecure', false), FILTER_VALIDATE_BOOLEAN);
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

    /**
     * Disk limit of each panel package, keyed by lower-case package name.
     *
     * FreeNetly API: GET /api/v1/packages (panel v1.51.0-beta.11+) returns
     * disk_mb. This is the fallback when an account has no package limit yet.
     *
     * @return array<string, string>
     */
    public function packageDiskLimits(): array
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            return [];
        }

        try {
            $data = $this->send('GET', '/api/v1/packages');
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                return [];
            }

            throw $exception;
        }

        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];
        $limits = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $name = strtolower(trim((string) ($row['name'] ?? '')));
            $diskMb = (int) ($row['disk_mb'] ?? 0);

            if ($name !== '' && $diskMb > 0) {
                $limits[$name] = $this->formatDiskMb($diskMb);
            }
        }

        return $limits;
    }

    /**
     * Turn a package disk limit in MB into a short label such as "1 GB".
     */
    private function formatDiskMb(int $diskMb): string
    {
        if ($diskMb >= 1024) {
            $gb = $diskMb / 1024;
            $label = fmod($gb, 1.0) === 0.0 ? (string) (int) $gb : rtrim(rtrim(number_format($gb, 1, '.', ''), '0'), '.');

            return $label.' GB';
        }

        return $diskMb.' MB';
    }

    /**
     * Hosting packages offered by the panel.
     *
     * WHM: listpkgs. FreeNetly API: GET /api/v1/packages (panel v1.51.0-beta.11+).
     *
     * @return list<array{id: string, name: string}>
     */
    public function packages(): array
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $data = $this->whm('listpkgs', ['want' => 'creatable']);
                $rows = $data['data']['pkg'] ?? [];

                if (! is_array($rows)) {
                    return [];
                }

                $packages = [];

                foreach ($rows as $row) {
                    $name = is_array($row) ? trim((string) ($row['name'] ?? '')) : trim((string) $row);

                    if ($name !== '') {
                        $packages[] = ['id' => $name, 'name' => $name];
                    }
                }

                return $packages;
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        try {
            $data = $this->send('GET', '/api/v1/packages');
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                throw new IntegrationException('This panel has no packages API. Update the FreeNetly panel to v1.51.0-beta.11 or newer, or connect WHM on port 2087.');
            }

            throw $exception;
        }

        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];
        $packages = [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $id = trim((string) ($row['id'] ?? ''));
            $name = trim((string) ($row['name'] ?? ''));

            if ($id !== '' && $name !== '') {
                $packages[] = ['id' => $id, 'name' => $name];
            }
        }

        return $packages;
    }

    /**
     * Create a hosting account on the panel.
     *
     * WHM: createacct. FreeNetly API: POST /api/v1/accounts with package_id from
     * the synced packages list.
     *
     * @param  array{domain: string, username: string, name: string, email: string, password: string, package: string}  $data
     * @return array<string, mixed>
     */
    public function createAccount(array $data): array
    {
        $domain = strtolower(trim($data['domain']));
        $username = trim($data['username']);
        $name = trim($data['name']);
        $email = trim($data['email']);
        $password = (string) $data['password'];
        $package = trim((string) ($data['package'] ?? ''));

        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $response = $this->whm('createacct', [
                    'username' => $username,
                    'domain' => $domain,
                    'plan' => $package !== '' ? $package : 'default',
                    'contactemail' => $email,
                    'password' => $password,
                    'maxpark' => 1,
                    'maxaddon' => 0,
                ]);

                $result = $response['data'] ?? [];

                return [
                    'id' => $username,
                    'name' => $username,
                    'domain' => $domain,
                    'email' => $email,
                    'package' => $package,
                    'ip' => is_array($result) ? (string) ($result['ip'] ?? '') : '',
                ];
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $packageRow = $this->packageRow($package);

        if (! $packageRow || ! ctype_digit((string) $packageRow->remote_id)) {
            throw new IntegrationException('The package "'.$package.'" is not synced from the panel. Sync packages in Integrations (or on the server in Servers), then select it on the hosting plan.');
        }

        $payload = [
            'domain' => $domain,
            'username' => $username,
            'name' => $name !== '' ? $name : $username,
            'email' => $email,
            'password' => $password,
            'package_id' => (int) $packageRow->remote_id,
        ];

        $attempt = 0;

        while (true) {
            try {
                $response = $this->send('POST', '/api/v1/accounts', $payload);
                break;
            } catch (IntegrationException $exception) {
                $message = $exception->getMessage();

                if (str_contains($message, 'HTTP 403') && str_contains($message, 'permission')) {
                    throw new IntegrationException(
                        'The panel API token cannot create accounts ('.$message.') On the panel, edit the API token and tick "Accounts: write", or make a new token with that permission. Then save the token in Integrations and set the order to active again.'
                    );
                }

                // The panel keeps one user per email. When this email already has
                // a panel login, use a tagged address that reaches the same inbox.
                if ($attempt < 3 && str_contains($message, 'HTTP 422') && stripos($message, 'email') !== false && stripos($message, 'taken') !== false) {
                    $attempt++;
                    $alias = $this->taggedEmail($email, $username, $attempt);

                    if ($alias === null) {
                        throw $exception;
                    }

                    $payload['email'] = $alias;
                    $email = $alias;

                    continue;
                }

                throw $exception;
            }
        }

        $account = is_array($response['data'] ?? null) ? $response['data'] : [];
        $accountPackage = $account['package'] ?? $package;

        return [
            'id' => (string) ($account['id'] ?? $username),
            'name' => (string) ($account['name'] ?? $account['username'] ?? $username),
            'domain' => (string) ($account['domain'] ?? $domain),
            'email' => (string) ($account['email'] ?? $email),
            'package' => is_array($accountPackage) ? (string) ($accountPackage['name'] ?? $package) : (string) $accountPackage,
            'ip' => '',
        ];
    }

    /**
     * The synced package row for this panel. A server's own synced package is
     * used first; the default panel package is the fallback.
     */
    private function packageRow(string $package): ?\App\Models\WhmPackage
    {
        if ($this->serverId !== null) {
            $row = \App\Models\WhmPackage::where('server_id', $this->serverId)->where('name', $package)->first();

            if ($row) {
                return $row;
            }
        }

        return \App\Models\WhmPackage::whereNull('server_id')->where('name', $package)->first();
    }

    /**
     * A second address that reaches the same inbox: name+tag@domain. The panel
     * allows one user per email, so a customer with a panel login needs a tag.
     */
    private function taggedEmail(string $email, string $username, int $attempt): ?string
    {
        $email = strtolower(trim($email));
        $at = strrpos($email, '@');

        if ($at === false || $at === 0) {
            return null;
        }

        $local = substr($email, 0, $at);
        $domain = substr($email, $at + 1);
        $tag = strtolower((string) preg_replace('/[^a-z0-9]/i', '', $username));

        if ($tag === '') {
            $tag = 'hosting';
        }

        if ($attempt > 1) {
            $tag .= (string) $attempt;
        }

        $suffix = '+'.$tag.'@'.$domain;

        if (strlen($suffix) >= 190) {
            return null;
        }

        return substr($local, 0, 190 - strlen($suffix)).$suffix;
    }

    /**
     * Live disk usage per hosting account from the panel.
     *
     * WHM: accountsummary for each username. FreeNetly API: GET /api/v1/accounts
     * (panel v1.51.0-beta.12+) returns disk_used and disk_limit for every account.
     *
     * @param  list<string>  $usernames  panel usernames to look up (WHM only)
     * @return array<string, array{disk_used: string, disk_limit: string}> keyed by lower-case remote id, username, name and domain
     */
    public function diskUsage(array $usernames = []): array
    {
        $map = [];

        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                foreach ($usernames as $username) {
                    $username = trim((string) $username);

                    if ($username === '') {
                        continue;
                    }

                    $data = $this->whm('accountsummary', ['user' => $username]);
                    $row = is_array($data['data'] ?? null) ? $data['data'] : [];
                    $used = $this->formatPanelMb($row['diskused'] ?? null);
                    $limit = $this->normalizeDiskLimit($this->formatPanelMb($row['disklimit'] ?? null));

                    if ($used === '' && $limit === '') {
                        continue;
                    }

                    $map[strtolower($username)] = ['disk_used' => $used, 'disk_limit' => $limit];
                }

                return $map;
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $data = $this->send('GET', '/api/v1/accounts');
        $rows = is_array($data['data'] ?? null) ? $data['data'] : [];

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $used = trim((string) ($row['disk_used'] ?? $row['diskused'] ?? ''));
            $limit = $this->normalizeDiskLimit((string) ($row['disk_limit'] ?? $row['disklimit'] ?? ''));

            if ($used === '' && $limit === '') {
                continue;
            }

            $usage = ['disk_used' => $used, 'disk_limit' => $limit];

            foreach (['id', 'username', 'name', 'domain'] as $key) {
                $value = strtolower(trim((string) ($row[$key] ?? '')));

                if ($value !== '') {
                    $map[$value] = $usage;
                }
            }
        }

        return $map;
    }

    /**
     * A zero disk limit means the panel has no limit for the package yet.
     * Drop it, so the dashboard shows the real used space only.
     */
    private function normalizeDiskLimit(string $limit): string
    {
        $limit = trim($limit);

        if ($limit === '') {
            return '';
        }

        if (preg_match('/^0+(?:\.0+)?\s*[a-zA-Z]*$/', $limit) === 1) {
            return '';
        }

        // "1.0 GB" reads better as "1 GB".
        if (preg_match('/^(\d+)\.0+\s*([a-zA-Z]+)$/', $limit, $matches) === 1) {
            return $matches[1].' '.$matches[2];
        }

        return $limit;
    }

    /**
     * WHM gives disk values in megabytes as a number, or "unlimited".
     */
    private function formatPanelMb(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        $text = trim((string) $value);

        if ($text === '') {
            return '';
        }

        if (strtolower($text) === 'unlimited') {
            return 'Unlimited';
        }

        return is_numeric($text) ? $text.'M' : $text;
    }

    /**
     * The address of the user panel (port 2083) on the panel host.
     */
    public function panelBaseUrl(): string
    {
        $host = $this->defaultHostname();

        return $host !== '' ? 'https://'.$host.':2083' : '';
    }

    /**
     * New account controls need the FreeNetly panel API token.
     */
    private function requirePanelApi(): void
    {
        if (! $this->configured()) {
            throw new IntegrationException('The panel is not configured. Add the panel URL and the API token in Integrations.');
        }

        if ($this->token() === '') {
            throw new IntegrationException('This control needs the FreeNetly panel API token. Add it in Integrations (FreeNetly Control Panel → API token).');
        }
    }

    /**
     * Sites, databases, mailboxes and disk use of one panel account.
     *
     * FreeNetly API: GET /api/v1/accounts/{account}/details.
     *
     * @return array<string, mixed>
     */
    public function accountDetails(int|string $accountId): array
    {
        $this->requirePanelApi();

        try {
            $reply = $this->send('GET', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/details');
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                throw new IntegrationException('This panel has no account details API. Update the FreeNetly panel to the newest version.');
            }

            throw $exception;
        }

        return is_array($reply['data'] ?? null) ? $reply['data'] : [];
    }

    /**
     * Set a new password on the panel and send it to the account email.
     *
     * FreeNetly API: POST /api/v1/accounts/{account}/password.
     *
     * @return array{message: string, password: string, email_sent: bool}
     */
    public function resetAccountPassword(int|string $accountId): array
    {
        $this->requirePanelApi();

        try {
            $reply = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/password', [
                'send_email' => true,
            ]);
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                throw new IntegrationException('This panel has no password API. Update the FreeNetly panel to the newest version.');
            }

            throw $exception;
        }

        $data = is_array($reply['data'] ?? null) ? $reply['data'] : [];

        return [
            'message' => (string) ($reply['message'] ?? 'A new password is set on the panel.'),
            'password' => (string) ($data['password'] ?? ''),
            'email_sent' => (bool) ($data['email_sent'] ?? false),
        ];
    }

    /**
     * Make a one-time password reset link for the user panel.
     *
     * FreeNetly API: POST /api/v1/accounts/{account}/reset-link.
     */
    public function passwordResetLink(int|string $accountId): string
    {
        $this->requirePanelApi();

        try {
            $reply = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/reset-link');
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                throw new IntegrationException('This panel has no reset link API. Update the FreeNetly panel to the newest version.');
            }

            throw $exception;
        }

        $url = trim((string) ($reply['data']['url'] ?? ''));

        if ($url === '') {
            throw new IntegrationException('The panel did not return a reset link.');
        }

        return $url;
    }

    /**
     * Change the main domain of an existing account.
     *
     * WHM: modifyacct. FreeNetly API: PATCH /api/v1/accounts/{account} with a
     * new domain. A panel without that route answers 404 or 405.
     */
    public function changeDomain(int|string $accountId, string $domain): string
    {
        $domain = strtolower(trim($domain));

        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $this->whm('modifyacct', [
                    'user' => (string) $accountId,
                    'domain' => $domain,
                ]);

                return 'The account domain is changed to '.$domain.' on the WHM panel.';
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        try {
            $reply = $this->send('PATCH', '/api/v1/accounts/'.rawurlencode((string) $accountId), [
                'domain' => $domain,
            ]);
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404') || str_contains($exception->getMessage(), 'HTTP 405')) {
                throw new IntegrationException('This panel cannot change an account domain through its API. Open a support ticket and an admin can change it on the panel.');
            }

            throw $exception;
        }

        return (string) ($reply['message'] ?? 'The account domain is changed to '.$domain.'.');
    }

    /**
     * Remove an account on the panel. The site files are archived by default,
     * or deleted when $deleteFiles is true.
     *
     * FreeNetly API: DELETE /api/v1/accounts/{account}.
     */
    public function terminateAccount(int|string $accountId, bool $deleteFiles = false): string
    {
        $this->requirePanelApi();

        try {
            $reply = $this->send('DELETE', '/api/v1/accounts/'.rawurlencode((string) $accountId), [
                'delete_files' => $deleteFiles,
            ]);
        } catch (IntegrationException $exception) {
            if (str_contains($exception->getMessage(), 'HTTP 404')) {
                throw new IntegrationException('This panel has no account remove API. Update the FreeNetly panel to the newest version.');
            }

            throw $exception;
        }

        return (string) ($reply['message'] ?? 'The account is removed from the panel.');
    }

    public function suspendAccount(int|string $accountId): string
    {
        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $this->whm('suspendacct', [
                    'user' => (string) $accountId,
                    'reason' => 'Suspended from the FreeNetly admin panel',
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
     * Move an existing hosting account to another package on the panel.
     *
     * WHM: changepackage. FreeNetly API: POST /api/v1/accounts/{account}/package.
     * Panels older than that route (before v1.51.0-beta.14) answer 404; then
     * this signs in to the panel admin page with the saved WHM admin login and
     * posts the Change package form, then checks the result with the API. The
     * panel refuses the change when the account uses more resources than the
     * new package allows.
     *
     * @return array{message: string, account: array<string, mixed>|null} The
     *                                                                      reply data of the panel API, when it has it.
     */
    public function changePackage(int|string $accountId, string $package): array
    {
        $package = trim($package);

        if ($package === '') {
            throw new IntegrationException('No panel package is picked on this hosting plan. Pick one in Admin → Hosting plans.');
        }

        if ($this->usesWhm() && ! $this->legacyFallback) {
            try {
                $this->whm('changepackage', [
                    'user' => (string) $accountId,
                    'pkgname' => $package,
                ]);

                return ['message' => 'The panel package is changed to '.$package.'.', 'account' => null];
            } catch (IntegrationException $exception) {
                if (! $this->canFallbackToLegacy($exception)) {
                    throw $exception;
                }

                $this->legacyFallback = true;
            }
        }

        $packageRow = $this->packageRow($package);

        if (! $packageRow || ! ctype_digit((string) $packageRow->remote_id)) {
            throw new IntegrationException('The package "'.$package.'" is not synced from the panel. Sync packages in Integrations (or on the server in Servers), then select it on the hosting plan.');
        }

        if ($this->baseUrl() === '') {
            throw new IntegrationException('Add the panel URL in Integrations first.');
        }

        // FreeNetly panel API: change the package with the synced package id.
        // The reply carries the account data for the local record. An older
        // panel answers 404: fall back to the admin page below.
        try {
            $reply = $this->send('POST', '/api/v1/accounts/'.rawurlencode((string) $accountId).'/package', [
                'package_id' => (int) $packageRow->remote_id,
            ]);

            $account = is_array($reply['data'] ?? null) ? $reply['data'] : null;

            return [
                'message' => (string) ($reply['message'] ?? 'The panel package is changed to '.$package.'.'),
                'account' => $account,
            ];
        } catch (IntegrationException $exception) {
            if (! str_contains($exception->getMessage(), 'HTTP 404')) {
                throw $exception;
            }
        }

        $username = $this->username();
        $password = $this->password();

        if ($username === '' || $password === '') {
            throw new IntegrationException('Add the WHM admin username and the WHM password in Integrations, or update the FreeNetly panel so it has the package change API.');
        }

        $jar = new CookieJar();

        try {
            $loginPage = $this->browser($jar)->get($this->baseUrl().'/login');
        } catch (ConnectionException $exception) {
            throw new IntegrationException($this->connectionMessage($exception));
        }

        $csrf = $this->csrfToken($loginPage->body());

        if ($csrf === '') {
            throw new IntegrationException('The panel login page did not return a security token.');
        }

        try {
            $this->browser($jar)->asForm()->post($this->baseUrl().'/login', [
                'email' => $username,
                'password' => $password,
                '_token' => $csrf,
            ]);

            $accounts = $this->browser($jar)->get($this->baseUrl().'/accounts');
        } catch (ConnectionException $exception) {
            throw new IntegrationException($this->connectionMessage($exception));
        }

        $path = rtrim((string) parse_url((string) $accounts->effectiveUri(), PHP_URL_PATH), '/');

        if ($path !== '/accounts') {
            throw new IntegrationException('The panel did not accept the saved WHM admin login. Check the WHM username and WHM password in Integrations. If two-factor login is on for that admin, turn it off.');
        }

        $csrf = $this->csrfToken($accounts->body()) ?: $csrf;

        try {
            $response = $this->browser($jar)->asForm()->post(
                $this->baseUrl().'/accounts/'.rawurlencode((string) $accountId).'/package',
                [
                    'package_id' => (int) $packageRow->remote_id,
                    '_token' => $csrf,
                ]
            );
        } catch (ConnectionException $exception) {
            throw new IntegrationException($this->connectionMessage($exception));
        }

        if ($response->status() >= 400) {
            throw new IntegrationException('The panel refused the package change (HTTP '.$response->status().'). Check the WHM admin login in Integrations.');
        }

        if ($this->token() !== '') {
            $data = $this->send('GET', '/api/v1/accounts');
            $rows = is_array($data['data'] ?? null) ? $data['data'] : [];

            foreach ($rows as $row) {
                if (! is_array($row) || (string) ($row['id'] ?? '') !== (string) $accountId) {
                    continue;
                }

                $currentRaw = $row['package'] ?? '';
                $current = is_array($currentRaw) ? (string) ($currentRaw['name'] ?? '') : (string) $currentRaw;

                if (strcasecmp(trim($current), $package) === 0) {
                    return ['message' => 'The panel package is changed to '.$package.'.', 'account' => $row];
                }

                throw new IntegrationException('The panel did not change the package to '.$package.'. The account may use more resources than this package allows. Check the account on the panel.');
            }
        } elseif (stripos($response->body(), 'is changed') !== false) {
            return ['message' => 'The panel package is changed to '.$package.'.', 'account' => null];
        }

        throw new IntegrationException('Could not confirm the package change on the panel. Check the account on the panel.');
    }

    /**
     * HTML request with its own cookie jar, for the panel admin pages.
     */
    private function browser(CookieJar $jar): PendingRequest
    {
        $request = Http::timeout((int) config('freenetly.timeout', 20))
            ->withOptions(['cookies' => $jar])
            ->withHeaders(['Accept' => 'text/html,application/xhtml+xml']);

        if ($this->insecure()) {
            $request = $request->withoutVerifying();
        }

        return $request;
    }

    private function csrfToken(string $html): string
    {
        if (preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $matches) === 1) {
            return html_entity_decode($matches[1], ENT_QUOTES);
        }

        if (preg_match('/name="_token"\s+value="([^"]+)"/i', $html, $matches) === 1) {
            return html_entity_decode($matches[1], ENT_QUOTES);
        }

        if (preg_match('/value="([^"]+)"\s+name="_token"/i', $html, $matches) === 1) {
            return html_entity_decode($matches[1], ENT_QUOTES);
        }

        return '';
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
     * Map a WHM listaccts row to the account shape used by FreeNetly.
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

            $response = match ($method) {
                'GET' => $request->get($url),
                'DELETE' => $request->delete($url, $data),
                'PATCH' => $request->patch($url, $data),
                default => $request->post($url, $data),
            };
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
