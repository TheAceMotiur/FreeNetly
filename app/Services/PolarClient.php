<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Client for Polar (polar.sh) checkout sessions and webhooks.
 */
class PolarClient
{
    public const API_VERSION = '2026-10';

    public function accessToken(): string
    {
        return trim((string) config('polar.access_token'));
    }

    public function webhookSecret(): string
    {
        return trim((string) config('polar.webhook_secret'));
    }

    public function environment(): string
    {
        return config('polar.environment') === 'production' ? 'production' : 'sandbox';
    }

    public function baseUrl(): string
    {
        return $this->environment() === 'production'
            ? 'https://api.polar.sh'
            : 'https://sandbox-api.polar.sh';
    }

    public function configured(): bool
    {
        return $this->accessToken() !== '';
    }

    public function webhookReady(): bool
    {
        return $this->webhookSecret() !== '';
    }

    /**
     * The Polar product id for an invoice: the first hosting plan with a
     * product id, otherwise the default product saved in Integrations.
     */
    public function productIdFor(Invoice $invoice): ?string
    {
        $invoice->loadMissing('orders');

        foreach ($invoice->orders as $order) {
            if ($order->type !== 'hosting' || $order->hosting_plan_id === null) {
                continue;
            }

            $id = trim((string) (HostingPlan::find($order->hosting_plan_id)?->polar_product_id ?? ''));

            if ($id !== '') {
                return $id;
            }
        }

        $fallback = trim((string) config('polar.product_id'));

        return $fallback !== '' ? $fallback : null;
    }

    /**
     * Create a Polar checkout session for an unpaid invoice and return its URL.
     * The invoice total is sent as an ad-hoc price so discounts and domains match.
     */
    public function createCheckoutUrl(Invoice $invoice, string $successUrl, string $returnUrl): string
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        if ($invoice->status !== 'unpaid') {
            throw new IntegrationException('This invoice does not wait for payment.');
        }

        $amount = (int) round(((float) $invoice->amount) * 100);

        if ($amount <= 0) {
            throw new IntegrationException('This invoice has no amount to pay.');
        }

        $productId = $this->productIdFor($invoice);

        if ($productId === null) {
            throw new IntegrationException('Polar needs a product ID. Add a Polar product ID to the hosting plan (Admin → Hosting plans), or a default one in Admin → Integrations → Polar.');
        }

        $invoice->loadMissing('user');

        $payload = [
            'products' => [$productId],
            'prices' => [
                $productId => [
                    ['amount_type' => 'fixed', 'price_amount' => $amount, 'price_currency' => 'usd'],
                ],
            ],
            'external_customer_id' => (string) $invoice->user_id,
            'success_url' => $successUrl,
            'return_url' => $returnUrl,
            'allow_discount_codes' => blank($invoice->coupon_code),
            'metadata' => [
                'invoice_id' => (string) $invoice->id,
                'invoice_number' => $invoice->number,
            ],
        ];

        if ($invoice->user?->email) {
            $payload['customer_email'] = $invoice->user->email;
        }

        if ($invoice->user?->name) {
            $payload['customer_name'] = $invoice->user->name;
        }

        $data = $this->send('POST', '/v1/checkouts/', $payload);
        $url = $data['url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new IntegrationException('Polar did not return a checkout link.');
        }

        $invoice->update([
            'polar_checkout_id' => is_string($data['id'] ?? null) ? $data['id'] : null,
        ]);

        return $url;
    }

    /**
     * Read one Polar product.
     *
     * @return array<string, mixed>
     */
    public function getProduct(string $id): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('GET', '/v1/products/'.rawurlencode($id));
    }

    /**
     * Update a Polar product name and/or price.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateProduct(string $id, array $payload): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('PATCH', '/v1/products/'.rawurlencode($id), $payload);
    }

    /**
     * Read a checkout session, including its status.
     *
     * @return array<string, mixed>
     */
    public function getCheckout(string $id): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('GET', '/v1/checkouts/'.rawurlencode($id));
    }

    /**
     * List orders, for example by checkout_id or subscription_id.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function listOrders(array $filters = []): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $data = $this->send('GET', '/v1/orders/', array_merge(['limit' => 10], $filters));

        return is_array($data['items'] ?? null) ? array_values($data['items']) : [];
    }

    /**
     * Start a recurring checkout for a monthly hosting order. The plan needs a
     * monthly Polar product. Metadata lets the webhook match the subscription
     * and each renewal payment to the order.
     */
    public function createSubscriptionCheckoutUrl(Order $order, HostingPlan $plan, string $successUrl, string $returnUrl): string
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $productId = trim((string) $plan->polar_product_id);

        if ($productId === '') {
            throw new IntegrationException('This plan has no Polar product yet. Link one in Admin → Hosting plans first.');
        }

        $order->loadMissing('user');

        $payload = [
            'products' => [$productId],
            'external_customer_id' => (string) $order->user_id,
            'success_url' => $successUrl,
            'return_url' => $returnUrl,
            'allow_discount_codes' => false,
            'metadata' => [
                'order_id' => (string) $order->id,
                'purpose' => 'subscription',
            ],
        ];

        if ($order->user?->email) {
            $payload['customer_email'] = $order->user->email;
        }

        if ($order->user?->name) {
            $payload['customer_name'] = $order->user->name;
        }

        $data = $this->send('POST', '/v1/checkouts/', $payload);
        $url = $data['url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, 'https://')) {
            throw new IntegrationException('Polar did not return a checkout link.');
        }

        return $url;
    }

    /**
     * Refund (part of) a paid Polar order. The amount is in cents and excludes
     * tax, as Polar expects. Returns the refund record.
     *
     * @return array<string, mixed>
     */
    public function refundOrder(string $orderId, int $amountCents, string $reason = 'customer_request', ?string $comment = null): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        if ($orderId === '' || $amountCents < 1) {
            throw new IntegrationException('The refund needs a Polar order id and an amount above zero.');
        }

        $payload = [
            'order_id' => $orderId,
            'reason' => $reason,
            'amount' => $amountCents,
        ];

        if ($comment !== null && trim($comment) !== '') {
            $payload['comment'] = trim($comment);
        }

        return $this->send('POST', '/v1/refunds/', $payload);
    }

    /**
     * Cancel a Polar subscription immediately.
     */
    public function cancelSubscription(string $id): void
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $this->send('DELETE', '/v1/subscriptions/'.rawurlencode($id));
    }

    public function testConnection(): string
    {
        $data = $this->send('GET', '/v1/products/', ['limit' => 1]);
        $count = is_array($data['items'] ?? null) ? count($data['items']) : 0;

        return 'Polar connection works ('.$this->environment().'). Products visible: '.$count.'.';
    }

    /**
     * List Polar products so admins can link a hosting plan to one.
     *
     * @return list<array<string, mixed>>
     */
    public function listProducts(): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $data = $this->send('GET', '/v1/products/', ['limit' => 100]);

        return is_array($data['items'] ?? null) ? array_values($data['items']) : [];
    }

    /**
     * Create a monthly recurring product in Polar for a hosting plan.
     *
     * @return array<string, mixed>
     */
    public function createProduct(string $name, float $price): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('POST', '/v1/products/', [
            'name' => $name,
            'recurring_interval' => 'month',
            'prices' => [[
                'amount_type' => 'fixed',
                'price_amount' => (int) round($price * 100),
            ]],
        ]);
    }

    /**
     * Promo codes are Polar discounts.
     *
     * @return list<array<string, mixed>>
     */
    public function listDiscounts(): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $data = $this->send('GET', '/v1/discounts/', ['limit' => 100]);

        return is_array($data['items'] ?? null) ? array_values($data['items']) : [];
    }

    /**
     * @return array<string, mixed>
     */
    public function getDiscount(string $id): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('GET', '/v1/discounts/'.rawurlencode($id));
    }

    /**
     * Find a Polar discount by its promo code. Returns null when no discount
     * uses this code.
     *
     * @return array<string, mixed>|null
     */
    public function findDiscountByCode(string $code): ?array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $code = strtoupper(trim($code));

        if ($code === '') {
            return null;
        }

        // The API "query" filter searches names, not codes. Read the list in pages.
        for ($page = 1; $page <= 10; $page++) {
            $data = $this->send('GET', '/v1/discounts/', ['limit' => 100, 'page' => $page]);
            $items = is_array($data['items'] ?? null) ? $data['items'] : [];

            foreach ($items as $item) {
                if (is_array($item) && strtoupper((string) ($item['code'] ?? '')) === $code) {
                    return $item;
                }
            }

            if (count($items) < 100) {
                break;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createDiscount(array $payload): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('POST', '/v1/discounts/', $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function updateDiscount(string $id, array $payload): array
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        return $this->send('PATCH', '/v1/discounts/'.rawurlencode($id), $payload);
    }

    public function deleteDiscount(string $id): void
    {
        if (! $this->configured()) {
            throw new IntegrationException('Polar is not set up. Add the Polar access token in Admin → Integrations.');
        }

        $this->send('DELETE', '/v1/discounts/'.rawurlencode($id));
    }

    /**
     * Verify a Polar webhook signature. Both the Standard Webhooks scheme
     * (secret generated on or after 8 Sep 2026) and the older scheme are tried.
     */
    public function verifyWebhook(string $payload, ?string $id, ?string $timestamp, ?string $signature): bool
    {
        $secret = $this->webhookSecret();

        if ($secret === '' || ! $id || ! $timestamp || ! $signature) {
            return false;
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $signed = $id.'.'.$timestamp.'.'.$payload;

        $keys = [];

        if (str_starts_with($secret, 'whsec_')) {
            $decoded = base64_decode(substr($secret, 6), true);

            if ($decoded !== false) {
                $keys[] = $decoded;
            }
        }

        // Polar's older scheme used the full secret string as the key.
        $keys[] = $secret;

        foreach (preg_split('/\s+/', trim($signature)) ?: [] as $part) {
            $pieces = explode(',', $part, 2);

            if (count($pieces) !== 2 || $pieces[0] !== 'v1') {
                continue;
            }

            foreach ($keys as $key) {
                $expected = base64_encode(hash_hmac('sha256', $signed, $key, true));

                if (hash_equals($expected, $pieces[1])) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        $url = $this->baseUrl().$path;

        try {
            $request = Http::acceptJson()
                ->timeout((int) config('polar.timeout', 20))
                ->withToken($this->accessToken())
                ->withHeaders(['Polar-Version' => self::API_VERSION]);

            $response = match ($method) {
                'GET' => $request->get($url, $data),
                'PATCH' => $request->patch($url, $data),
                'DELETE' => $request->delete($url, $data ?: null),
                default => $request->post($url, $data),
            };
        } catch (ConnectionException $exception) {
            throw new IntegrationException('Polar could not be reached: '.$exception->getMessage());
        }

        $json = null;

        try {
            $json = $response->json();
        } catch (\Throwable) {
            // Not JSON: handled below.
        }

        if (! $response->successful()) {
            $reason = is_array($json) ? ($json['detail'] ?? $json['error_description'] ?? $json['error'] ?? $json['message'] ?? null) : null;

            if (is_array($reason)) {
                $reason = json_encode($reason);
            }

            throw new IntegrationException(
                'Polar refused the request (HTTP '.$response->status().')'.($reason ? ': '.$reason : '.').' Check the access token and environment.'
            );
        }

        if (! is_array($json)) {
            if ($method === 'DELETE' && trim($response->body()) === '') {
                return [];
            }

            throw new IntegrationException('Polar returned an unexpected response.');
        }

        return $json;
    }
}
