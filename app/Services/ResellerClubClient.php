<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Order;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Client for the ResellerClub HTTP API (legacy JSON API).
 *
 * Authentication uses auth-userid (reseller id) and api-key as query or form
 * parameters. Sandbox and test URLs need demo credentials from ResellerClub.
 */
class ResellerClubClient
{
    public function resellerId(): string
    {
        return trim((string) config('resellerclub.reseller_id'));
    }

    public function apiKey(): string
    {
        return trim((string) config('resellerclub.api_key'));
    }

    public function configured(): bool
    {
        return $this->resellerId() !== '' && $this->apiKey() !== '';
    }

    public function environment(): string
    {
        return (string) config('resellerclub.environment', 'sandbox');
    }

    public function baseUrl(): string
    {
        return match ($this->environment()) {
            'live' => 'https://httpapi.com/api',
            'test' => 'https://test.httpapi.com/api',
            default => 'https://sandbox.httpapi.com/api',
        };
    }

    /**
     * @return list<string>
     */
    public function nameservers(): array
    {
        return array_values(array_filter((array) config('resellerclub.nameservers', [])));
    }

    /**
     * Check availability for a list of second-level names across TLDs.
     *
     * @param  list<string>  $names
     * @param  list<string>  $tlds
     * @return array<string, string> full domain => registrar status
     *                               (available, regthroughus, regthroughothers, unknown, ...)
     */
    public function availability(array $names, array $tlds): array
    {
        $response = $this->request('GET', 'domains/available.json', [
            'domain-name' => array_values($names),
            'tlds' => array_values($tlds),
        ]);

        $statuses = [];

        foreach ($response as $domain => $row) {
            if (is_array($row) && isset($row['status'])) {
                $statuses[strtolower((string) $domain)] = (string) $row['status'];
            }
        }

        return $statuses;
    }

    /**
     * Check that the API credentials work. Returns a small status sample.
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
     * Creates the ResellerClub customer account once per user, adds a contact
     * for this order, then registers the domain.
     *
     * @param  array<string, string>  $contact  name, email, company, address_line_1, city, state, postal_code, country, phone_cc, phone
     * @return array{customer_id: string, contact_id: string, order_id: string}
     */
    public function register(User $user, array $contact, string $fullDomain, int $years, ?Order $order = null): array
    {
        [$name, $tld] = array_pad(explode('.', strtolower(trim($fullDomain)), 2), 2, '');

        if ($name === '' || $tld === '') {
            throw new IntegrationException('The domain name '.$fullDomain.' is not valid for registration.');
        }

        $customerId = (string) ($user->resellerclub_customer_id ?? '');

        if ($customerId === '') {
            $customerId = $this->createCustomer($contact);
            $user->forceFill(['resellerclub_customer_id' => $customerId])->save();
        }

        $contactId = $this->createContact($contact);

        $params = [
            'domain-name' => $name,
            'tlds' => $tld,
            'years' => max(1, $years),
            'ns' => $this->nameservers(),
            'customer-id' => $customerId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
            'invoice-option' => (string) config('resellerclub.invoice_option', 'NoInvoice'),
            'protect-privacy' => 'false',
        ];

        if ($order !== null) {
            $params['order-id'] = 'onenetly-order-'.$order->id;
        }

        $response = $this->request('POST', 'domains/register.json', $params);

        $orderId = $response['entityid'] ?? $response['orderid'] ?? null;

        if ($orderId === null || $orderId === '') {
            throw new IntegrationException('ResellerClub did not return an order id for '.$fullDomain.'.');
        }

        return [
            'customer_id' => $customerId,
            'contact_id' => $contactId,
            'order_id' => (string) $orderId,
        ];
    }

    /**
     * Transfer a domain name in from another registrar. The domain must be
     * unlocked at the current registrar. ResellerClub sends a transfer
     * approval email to the admin contact; the transfer can take up to 5 days.
     *
     * @param  array<string, string>  $contact
     * @return array{customer_id: string, contact_id: string, order_id: string}
     */
    public function transfer(User $user, array $contact, string $fullDomain, int $years, ?string $authCode = null, ?Order $order = null): array
    {
        [$name, $tld] = array_pad(explode('.', strtolower(trim($fullDomain)), 2), 2, '');

        if ($name === '' || $tld === '') {
            throw new IntegrationException('The domain name '.$fullDomain.' is not valid for a transfer.');
        }

        $customerId = (string) ($user->resellerclub_customer_id ?? '');

        if ($customerId === '') {
            $customerId = $this->createCustomer($contact);
            $user->forceFill(['resellerclub_customer_id' => $customerId])->save();
        }

        $contactId = $this->createContact($contact);

        $params = [
            'domain-name' => $name,
            'tlds' => $tld,
            'ns' => $this->nameservers(),
            'customer-id' => $customerId,
            'reg-contact-id' => $contactId,
            'admin-contact-id' => $contactId,
            'tech-contact-id' => $contactId,
            'billing-contact-id' => $contactId,
            'invoice-option' => (string) config('resellerclub.invoice_option', 'NoInvoice'),
            'protect-privacy' => 'false',
        ];

        if ($authCode !== null && trim($authCode) !== '') {
            $params['auth-code'] = trim($authCode);
        }

        if ($order !== null) {
            $params['order-id'] = 'onenetly-transfer-'.$order->id;
        }

        $response = $this->request('POST', 'domains/transfer.json', $params);

        $orderId = $response['entityid'] ?? $response['orderid'] ?? null;

        if ($orderId === null || $orderId === '') {
            throw new IntegrationException('ResellerClub did not return an order id for the transfer of '.$fullDomain.'.');
        }

        return [
            'customer_id' => $customerId,
            'contact_id' => $contactId,
            'order_id' => (string) $orderId,
        ];
    }

    /**
     * Submit the transfer auth code for an inbound transfer that is waiting
     * for it. ResellerClub accepts the code and the transfer continues.
     */
    public function submitTransferAuthCode(string $registrarOrderId, string $authCode): void
    {
        $this->request('POST', 'domains/transfer/submit-auth-code.json', [
            'order-id' => $registrarOrderId,
            'auth-code' => $authCode,
        ]);
    }

    /**
     * Read the current state of a domain order: expiry date, status and more.
     *
     * @return array<string, mixed>
     */
    public function domainDetails(string $registrarOrderId): array
    {
        return $this->request('GET', 'domains/details.json', [
            'order-id' => $registrarOrderId,
            'options' => 'All',
        ]);
    }

    /**
     * @param  array<string, string>  $contact
     */
    private function createCustomer(array $contact): string
    {
        $response = $this->request('POST', 'customers/signup.json', [
            'username' => $contact['email'],
            'passwd' => Str::password(14, symbols: false).random_int(10, 99),
            'name' => $contact['name'],
            'company' => $this->company($contact),
            'address-line-1' => $contact['address_line_1'],
            'city' => $contact['city'],
            'state' => $contact['state'],
            'country' => strtoupper($contact['country']),
            'zipcode' => $contact['postal_code'],
            'phone-cc' => $contact['phone_cc'],
            'phone' => $contact['phone'],
            'lang-pref' => (string) config('resellerclub.lang_pref', 'en'),
        ]);

        $id = $response['customer-id'] ?? $response['customerid'] ?? null;

        if ($id === null || $id === '') {
            throw new IntegrationException('ResellerClub did not return a customer id. Check that the email address is not already a ResellerClub customer.');
        }

        return (string) $id;
    }

    /**
     * @param  array<string, string>  $contact
     */
    private function createContact(array $contact): string
    {
        $response = $this->request('POST', 'contacts/add.json', [
            'name' => $contact['name'],
            'company' => $this->company($contact),
            'email' => $contact['email'],
            'address-line-1' => $contact['address_line_1'],
            'city' => $contact['city'],
            'state' => $contact['state'],
            'country' => strtoupper($contact['country']),
            'zipcode' => $contact['postal_code'],
            'phone-cc' => $contact['phone_cc'],
            'phone' => $contact['phone'],
            'type' => 'Contact',
        ]);

        $id = $response['contact-id'] ?? $response['contactid'] ?? null;

        if ($id === null || $id === '') {
            throw new IntegrationException('ResellerClub did not return a contact id.');
        }

        return (string) $id;
    }

    /**
     * @param  array<string, string>  $contact
     */
    private function company(array $contact): string
    {
        $company = trim((string) ($contact['company'] ?? ''));

        return $company !== '' ? $company : 'N/A';
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, array $params = []): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('ResellerClub is not configured. Add the reseller ID and API key in the admin panel (Integrations).');
        }

        $payload = [
            'auth-userid' => $this->resellerId(),
            'api-key' => $this->apiKey(),
        ] + $params;

        $url = $this->baseUrl().'/'.$path;
        $timeout = (int) config('resellerclub.timeout', 20);

        try {
            if ($method === 'GET') {
                $response = Http::acceptJson()
                    ->timeout($timeout)
                    ->get($url.'?'.$this->encodeQuery($payload));
            } else {
                $response = Http::acceptJson()
                    ->timeout($timeout)
                    ->withBody($this->encodeQuery($payload), 'application/x-www-form-urlencoded')
                    ->post($url);
            }
        } catch (ConnectionException $exception) {
            throw new IntegrationException('ResellerClub could not be reached: '.$exception->getMessage());
        }

        $json = null;
        try {
            $json = $response->json();
        } catch (\Throwable) {
            // Not JSON: handled below.
        }

        if (is_array($json) && (($json['status'] ?? null) === 'ERROR' || isset($json['error']))) {
            $message = $json['message'] ?? $json['error'] ?? 'The registrar returned an error.';

            throw new IntegrationException('ResellerClub: '.(is_string($message) ? $message : json_encode($message)));
        }

        if (! $response->successful()) {
            $message = is_array($json) ? ($json['message'] ?? null) : null;

            throw new IntegrationException(
                'ResellerClub refused the request (HTTP '.$response->status().')'.($message ? ': '.$message : '.')
            );
        }

        if (! is_array($json)) {
            throw new IntegrationException('ResellerClub returned an unexpected response. Check RESELLERCLUB_ENV and your credentials.');
        }

        return $json;
    }

    /**
     * ResellerClub expects repeated keys for arrays: ns=a&ns=b, not ns[]=a.
     *
     * @param  array<string, mixed>  $params
     */
    private function encodeQuery(array $params): string
    {
        $parts = [];

        foreach ($params as $key => $value) {
            $values = is_array($value) ? $value : [$value];

            foreach ($values as $item) {
                $parts[] = rawurlencode((string) $key).'='.rawurlencode((string) $item);
            }
        }

        return implode('&', $parts);
    }
}
