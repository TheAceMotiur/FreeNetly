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
     *
     * @var list<string>
     */
    private const SUCCESS_CODES = ['300', '301', '302'];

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
        $name = 'onenetly-connection-test-'.random_int(100000, 999999);

        return $this->availability([$name], ['com']);
    }

    /**
     * Register a domain for a OneNetly customer.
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
