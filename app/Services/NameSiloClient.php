<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for the NameSilo Domain API (version 1, JSON responses).
 *
 * All operations use GET. The API key is sent as the "key" query parameter.
 * Responses use the shape { request: {...}, reply: { code: 300, detail: ... } }.
 */
class NameSiloClient
{
    /**
     * Reply codes that mean the operation worked. 301 and 302 are success
     * with a warning (for example, the account default contact was used).
     * 250-253 mean the domain was already in the requested state.
     *
     * @var list<string>
     */
    private const SUCCESS_CODES = ['250', '251', '252', '253', '300', '301', '302'];

    public function apiKey(): string
    {
        return trim((string) config('namesilo.api_key'));
    }

    public function configured(): bool
    {
        return $this->apiKey() !== '';
    }

    public function environment(): string
    {
        return (string) config('namesilo.environment', 'sandbox');
    }

    public function baseUrl(): string
    {
        return $this->environment() === 'live'
            ? 'https://www.namesilo.com/api'
            : 'https://sandbox.namesilo.com/api';
    }

    /**
     * @return list<string>
     */
    public function nameservers(): array
    {
        return array_values(array_filter((array) config('namesilo.nameservers', [])));
    }

    /**
     * Check availability for names across TLDs.
     *
     * @param  list<string>  $names
     * @param  list<string>  $tlds
     * @return array<string, string> full domain => registrar status
     *                               (available, unavailable, invalid, unknown)
     */
    public function availability(array $names, array $tlds): array
    {
        $domains = [];

        foreach ($names as $name) {
            $name = strtolower(trim((string) $name));

            if ($name === '') {
                continue;
            }

            foreach ($tlds as $tld) {
                $tld = strtolower(trim((string) $tld));

                if ($tld !== '') {
                    $domains[] = $name.'.'.$tld;
                }
            }
        }

        $domains = array_values(array_unique($domains));

        if ($domains === []) {
            return [];
        }

        $statuses = array_fill_keys($domains, 'unknown');

        // NameSilo accepts up to 200 domains in one request.
        foreach (array_chunk($domains, 200) as $chunk) {
            $reply = $this->request('checkRegisterAvailability', [
                'domains' => implode(',', $chunk),
            ]);

            foreach ($this->domainList($reply['available'] ?? null) as $domain) {
                $statuses[strtolower($domain)] = 'available';
            }

            foreach ($this->domainList($reply['unavailable'] ?? null) as $domain) {
                $statuses[strtolower($domain)] = 'unavailable';
            }

            foreach ($this->domainList($reply['invalid'] ?? null) as $domain) {
                $statuses[strtolower($domain)] = 'invalid';
            }
        }

        return $statuses;
    }

    /**
     * Check that the API key works. Returns a small status sample.
     *
     * @return array<string, string>
     */
    public function testConnection(): array
    {
        $name = 'freenetly-connection-test-'.random_int(100000, 999999);

        return $this->availability([$name], ['com']);
    }

    /**
     * Register a domain for a FreeNetly customer.
     *
     * @param  array<string, string>  $contact  name, email, company, address_line_1, city, state, postal_code, country, phone_cc, phone
     * @return array{order_id: string}
     */
    public function register(array $contact, string $fullDomain, int $years, ?Order $order = null): array
    {
        $domain = strtolower(trim($fullDomain));
        [$name, $tld] = array_pad(explode('.', $domain, 2), 2, '');

        if ($name === '' || $tld === '') {
            throw new IntegrationException('The domain name '.$fullDomain.' is not valid for registration.');
        }

        $reply = $this->request('registerDomain', array_merge([
            'domain' => $domain,
            'years' => max(1, min(10, $years)),
            'private' => '0',
            'auto_renew' => '0',
        ], $this->nameserverParams(), $this->contactParams($contact)));

        $message = $reply['detail'] ?? 'success';

        return [
            'order_id' => $this->registeredDomain($reply, $domain),
            'message' => is_string($message) ? $message : 'success',
        ];
    }

    /**
     * Transfer a domain name in from another registrar. The domain must be
     * unlocked at the current registrar. The transfer can take up to 5 days.
     *
     * @param  array<string, string>  $contact
     * @return array{order_id: string}
     */
    public function transfer(array $contact, string $fullDomain, int $years, ?string $authCode = null, ?Order $order = null): array
    {
        $domain = strtolower(trim($fullDomain));
        [$name, $tld] = array_pad(explode('.', $domain, 2), 2, '');

        if ($name === '' || $tld === '') {
            throw new IntegrationException('The domain name '.$fullDomain.' is not valid for a transfer.');
        }

        $params = array_merge([
            'domain' => $domain,
            'private' => '0',
            'auto_renew' => '0',
        ], $this->nameserverParams(), $this->contactParams($contact));

        if ($authCode !== null && trim($authCode) !== '') {
            $params['auth'] = trim($authCode);
        }

        $reply = $this->request('transferDomain', $params);

        $message = $reply['detail'] ?? 'success';

        return [
            'order_id' => $this->registeredDomain($reply, $domain),
            'message' => is_string($message) ? $message : 'success',
        ];
    }

    /**
     * Give the missing auth code for an inbound transfer that is waiting for it.
     */
    public function submitTransferAuthCode(string $registrarOrderId, string $authCode): void
    {
        $domain = strtolower(trim($registrarOrderId));

        // New rows store the domain name. Old ResellerClub order ids are not domains.
        if (! str_contains($domain, '.')) {
            throw new IntegrationException('The saved transfer order id is not a domain name. Ask the customer to start the transfer again.');
        }

        $this->request('transferUpdateChangeEPPCode', [
            'domain' => $domain,
            'auth' => trim($authCode),
        ]);
    }

    /**
     * Read the current state of a domain: expiry date, status and more.
     *
     * @return array<string, mixed> the reply from the API
     */
    public function domainDetails(string $registrarOrderId): array
    {
        return $this->request('getDomainInfo', [
            'domain' => strtolower(trim($registrarOrderId)),
        ]);
    }

    /**
     * Renew a domain at the registrar.
     *
     * @return array<string, mixed>
     */
    public function renew(string $domain, int $years): array
    {
        $domain = strtolower(trim($domain));

        if ($domain === '' || ! str_contains($domain, '.')) {
            throw new IntegrationException('The domain name '.$domain.' is not valid for renewal.');
        }

        return $this->request('renewDomain', [
            'domain' => $domain,
            'years' => max(1, min(10, $years)),
        ]);
    }

    /**
     * List the DNS records of a domain.
     *
     * @return list<array{record_id: string, type: string, host: string, value: string, ttl: string, distance: string}>
     */
    public function dnsRecords(string $domain): array
    {
        $reply = $this->request('dnsListRecords', [
            'domain' => strtolower(trim($domain)),
        ]);

        $rows = $reply['resource_record'] ?? [];

        if (! is_array($rows)) {
            return [];
        }

        // A single record comes back as one object, not a list.
        if (isset($rows['record_id'])) {
            $rows = [$rows];
        }

        $records = [];

        foreach ($rows as $row) {
            if (! is_array($row) || ! isset($row['record_id'])) {
                continue;
            }

            $records[] = [
                'record_id' => (string) $row['record_id'],
                'type' => strtoupper((string) ($row['type'] ?? '')),
                'host' => (string) ($row['host'] ?? ''),
                'value' => (string) ($row['value'] ?? ''),
                'ttl' => (string) ($row['ttl'] ?? ''),
                'distance' => (string) ($row['distance'] ?? ''),
            ];
        }

        return $records;
    }

    /**
     * Add a DNS record. $record has rrtype, rrhost, rrvalue and optional rrdistance, rrttl.
     *
     * @param  array<string, string|int>  $record
     * @return array<string, mixed>
     */
    public function addDnsRecord(string $domain, array $record): array
    {
        return $this->request('dnsAddRecord', array_merge(
            ['domain' => strtolower(trim($domain))],
            $record
        ));
    }

    /**
     * Update a DNS record. A record type cannot be changed after it is added.
     *
     * @param  array<string, string|int>  $record
     * @return array<string, mixed>
     */
    public function updateDnsRecord(string $domain, string $recordId, array $record): array
    {
        return $this->request('dnsUpdateRecord', array_merge(
            [
                'domain' => strtolower(trim($domain)),
                'rrid' => $recordId,
            ],
            $record
        ));
    }

    /**
     * Delete a DNS record.
     *
     * @return array<string, mixed>
     */
    public function deleteDnsRecord(string $domain, string $recordId): array
    {
        return $this->request('dnsDeleteRecord', [
            'domain' => strtolower(trim($domain)),
            'rrid' => $recordId,
        ]);
    }

    /**
     * Change the nameservers of a domain (2 to 13 nameservers).
     *
     * @param  list<string>  $nameservers
     * @return array<string, mixed>
     */
    public function changeNameservers(string $domain, array $nameservers): array
    {
        $params = ['domain' => strtolower(trim($domain))];

        foreach (array_values($nameservers) as $index => $nameserver) {
            if ($index >= 13) {
                break;
            }

            $params['ns'.($index + 1)] = strtolower(trim((string) $nameserver));
        }

        return $this->request('changeNameServers', $params);
    }

    /**
     * @return array<string, mixed>
     */
    public function lockDomain(string $domain): array
    {
        return $this->request('domainLock', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function unlockDomain(string $domain): array
    {
        return $this->request('domainUnlock', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function addPrivacy(string $domain): array
    {
        return $this->request('addPrivacy', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function removePrivacy(string $domain): array
    {
        return $this->request('removePrivacy', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function addAutoRenewal(string $domain): array
    {
        return $this->request('addAutoRenewal', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function removeAutoRenewal(string $domain): array
    {
        return $this->request('removeAutoRenewal', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * Ask NameSilo to email the EPP transfer code to the admin contact.
     *
     * @return array<string, mixed>
     */
    public function retrieveAuthCode(string $domain): array
    {
        return $this->request('retrieveAuthCode', ['domain' => strtolower(trim($domain))]);
    }

    /**
     * @param  array<string, mixed>  $reply
     */
    private function registeredDomain(array $reply, string $fallback): string
    {
        $domain = $reply['domain'] ?? null;

        return is_string($domain) && trim($domain) !== '' ? strtolower(trim($domain)) : $fallback;
    }

    /**
     * @return array<string, string>
     */
    private function nameserverParams(): array
    {
        $params = [];

        foreach (array_values($this->nameservers()) as $index => $nameserver) {
            if ($index >= 13) {
                break;
            }

            $params['ns'.($index + 1)] = $nameserver;
        }

        return $params;
    }

    /**
     * NameSilo contact fields: fn, ln, ad, cy, st, zp, ct, em, ph (+ cp).
     *
     * @param  array<string, string>  $contact
     * @return array<string, string>
     */
    private function contactParams(array $contact): array
    {
        $name = trim((string) ($contact['name'] ?? ''));
        $parts = preg_split('/\s+/', $name, 2) ?: [];
        $first = $this->limit($parts[0] ?? '', 32);
        $last = $this->limit($parts[1] ?? ($first !== '' ? '-' : ''), 32);

        $params = [
            'fn' => $first,
            'ln' => $last,
            'ad' => $this->limit((string) ($contact['address_line_1'] ?? ''), 128),
            'cy' => $this->limit((string) ($contact['city'] ?? ''), 64),
            'st' => $this->limit((string) ($contact['state'] ?? ''), 64),
            'zp' => $this->limit((string) ($contact['postal_code'] ?? ''), 16),
            'ct' => $this->limit(strtoupper(trim((string) ($contact['country'] ?? ''))), 4),
            'em' => $this->limit(strtolower(trim((string) ($contact['email'] ?? ''))), 128),
        ];

        $company = $this->limit(trim((string) ($contact['company'] ?? '')), 64);

        if ($company !== '') {
            $params['cp'] = $company;
        }

        $cc = preg_replace('/\D+/', '', (string) ($contact['phone_cc'] ?? '')) ?? '';
        $phone = preg_replace('/\D+/', '', (string) ($contact['phone'] ?? '')) ?? '';

        if ($phone !== '') {
            $params['ph'] = $this->limit(($cc !== '' ? '+'.$cc : '+1').'.'.$phone, 32);
        }

        return array_filter($params, fn (string $value): bool => $value !== '');
    }

    private function limit(string $value, int $max): string
    {
        return mb_substr(trim($value), 0, $max);
    }

    /**
     * Pull domain names from an availability reply list. NameSilo returns a
     * single object when there is one domain, and a list when there are more.
     *
     * @return list<string>
     */
    private function domainList(mixed $value): array
    {
        if (! is_array($value) || $value === []) {
            return [];
        }

        // Single object: {"domain": "example.com"}.
        if (isset($value['domain']) && is_string($value['domain'])) {
            return [trim($value['domain'])];
        }

        $domains = [];

        foreach ($value as $item) {
            if (is_array($item) && isset($item['domain']) && is_string($item['domain'])) {
                $domains[] = trim($item['domain']);
            } elseif (is_string($item)) {
                $domains[] = trim($item);
            }
        }

        return array_values(array_filter($domains));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    /**
     * All TLD prices from NameSilo. Returns a map:
     * tld => ['registration' => float, 'renewal' => float, 'transfer' => float].
     *
     * @return array<string, array{registration: float, renewal: float, transfer: float}>
     */
    public function tldPrices(): array
    {
        $reply = $this->request('getPrices');
        $source = $reply['pricing'] ?? $reply['prices'] ?? $reply['tlds'] ?? $reply;

        if (! is_array($source)) {
            return [];
        }

        $rows = [];

        // Shape: { pricing: { com: { registration: 9.99, ... }, ... } }
        // Shape: { pricing: [ { tld: 'com', registration: 9.99, ... }, ... ] }
        if (array_is_list($source)) {
            foreach ($source as $item) {
                if (! is_array($item)) {
                    continue;
                }

                $tld = $item['tld'] ?? $item['extension'] ?? $item['name'] ?? null;

                if (is_string($tld)) {
                    $this->addTldPriceRow($rows, $tld, $item);
                } else {
                    foreach ($item as $key => $row) {
                        if (is_string($key)) {
                            $this->addTldPriceRow($rows, $key, $row);
                        }
                    }
                }
            }

            return $this->normalizeTldPrices($rows);
        }

        // Shape: { pricing: { registration: { com: 9.99 }, renewal: { com: 12.99 }, ... } }
        $typeArrays = false;

        foreach (['registration', 'renewal', 'transfer'] as $type) {
            if (isset($source[$type]) && is_array($source[$type])) {
                $typeArrays = true;
            }
        }

        if ($typeArrays && ! isset($source['tld']) && ! isset($source['extension'])) {
            foreach (['registration', 'renewal', 'transfer'] as $type) {
                if (! isset($source[$type]) || ! is_array($source[$type])) {
                    continue;
                }

                foreach ($source[$type] as $tld => $value) {
                    if (! is_string($tld)) {
                        continue;
                    }

                    $row = $rows[strtolower($tld)] ?? [];
                    $price = $this->numericPrice($value);

                    if ($price !== null) {
                        $row[$type] = $price;
                    }

                    $rows[strtolower($tld)] = $row;
                }
            }

            return $this->normalizeTldPrices($rows);
        }

        foreach ($source as $tld => $row) {
            if (is_string($tld)) {
                $this->addTldPriceRow($rows, $tld, $row);
            }
        }

        return $this->normalizeTldPrices($rows);
    }

    /**
     * @param  array<string, array<string, float>>  $rows
     */
    private function addTldPriceRow(array &$rows, string $tld, mixed $row): void
    {
        $tld = strtolower(ltrim(trim($tld), '.'));

        if (! preg_match('/^[a-z0-9][a-z0-9.-]{0,62}$/', $tld)) {
            return;
        }

        if (is_numeric($row)) {
            $rows[$tld] = ['registration' => (float) $row, 'renewal' => (float) $row, 'transfer' => (float) $row];

            return;
        }

        if (! is_array($row)) {
            return;
        }

        $registration = $this->priceField($row, ['registration', 'register', 'registration_price', 'price']);

        if ($registration === null) {
            return;
        }

        $renewal = $this->priceField($row, ['renewal', 'renew', 'renewal_price']);
        $transfer = $this->priceField($row, ['transfer', 'transfer_price']);

        $rows[$tld] = [
            'registration' => $registration,
            'renewal' => $renewal ?? $registration,
            'transfer' => $transfer ?? $registration,
        ];
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<string>  $keys
     */
    private function priceField(array $row, array $keys): ?float
    {
        foreach ($keys as $key) {
            if (array_key_exists($key, $row) && $row[$key] !== null && $row[$key] !== '') {
                $value = $this->numericPrice($row[$key]);

                if ($value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    private function numericPrice(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = $value['price'] ?? $value['amount'] ?? $value['value'] ?? null;
        }

        if (is_numeric($value) && (float) $value > 0) {
            return (float) $value;
        }

        return null;
    }

    /**
     * @param  array<string, array<string, float>>  $rows
     * @return array<string, array{registration: float, renewal: float, transfer: float}>
     */
    private function normalizeTldPrices(array $rows): array
    {
        $prices = [];

        foreach ($rows as $tld => $row) {
            if (! isset($row['registration']) || $row['registration'] <= 0) {
                continue;
            }

            $prices[$tld] = [
                'registration' => (float) $row['registration'],
                'renewal' => (float) ($row['renewal'] ?? $row['registration']),
                'transfer' => (float) ($row['transfer'] ?? $row['registration']),
            ];
        }

        ksort($prices);

        return $prices;
    }

    private function request(string $operation, array $params = []): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('NameSilo is not configured. Add the API key in the admin panel (Integrations).');
        }

        $url = rtrim($this->baseUrl(), '/').'/'.$operation;
        $query = [
            'version' => (string) config('namesilo.version', '1'),
            'type' => 'json',
            'key' => $this->apiKey(),
        ] + $params;
        $timeout = (int) config('namesilo.timeout', 20);

        try {
            $response = Http::acceptJson()
                ->timeout($timeout)
                ->get($url, $query);
        } catch (ConnectionException $exception) {
            throw new IntegrationException('NameSilo could not be reached: '.$exception->getMessage());
        }

        $json = null;

        try {
            $json = $response->json();
        } catch (\Throwable) {
            // Not JSON: handled below.
        }

        if (! is_array($json)) {
            throw new IntegrationException('NameSilo returned an unexpected response. Check NAMESILO_ENV and your API key.');
        }

        $reply = $json['reply'] ?? null;

        if (! is_array($reply)) {
            throw new IntegrationException('NameSilo returned an unexpected response with no reply. Check NAMESILO_ENV and your API key.');
        }

        $code = (string) ($reply['code'] ?? '');
        $detail = $reply['detail'] ?? $reply['message'] ?? 'The registrar returned an error.';
        $message = is_string($detail) ? $detail : (json_encode($detail) ?: 'The registrar returned an error.');

        if (! in_array($code, self::SUCCESS_CODES, true)) {
            throw new IntegrationException('NameSilo: '.$message);
        }

        if (! $response->successful()) {
            throw new IntegrationException('NameSilo refused the request (HTTP '.$response->status().'): '.$message);
        }

        return $reply;
    }
}
