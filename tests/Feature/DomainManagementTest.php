<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class DomainManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    private function makeUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Test '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ], $attributes));
    }

    private function fakeNameSilo(array $overrides = []): void
    {
        Http::fake(function ($request) use ($overrides) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            $operation = basename($path);

            if (isset($overrides[$operation])) {
                $reply = $overrides[$operation];
            } else {
                $reply = match ($operation) {
                    'getDomainInfo' => [
                        'code' => '300',
                        'detail' => 'success',
                        'created' => '2024-01-11',
                        'expires' => now()->addYear()->toDateString(),
                        'status' => 'Active',
                        'locked' => 'Yes',
                        'private' => 'No',
                        'auto_renew' => 'No',
                        'forward_url' => 'N/A',
                        'email_verification_required' => 'No',
                        'nameservers' => [
                            ['nameserver' => 'NS1.EXAMPLE.TEST', 'position' => 1],
                            ['nameserver' => 'NS2.EXAMPLE.TEST', 'position' => 2],
                        ],
                    ],
                    'dnsListRecords' => [
                        'code' => '300',
                        'detail' => 'success',
                        'resource_record' => [
                            ['record_id' => 'rec1', 'type' => 'A', 'host' => 'www.managed.test', 'value' => '203.0.113.10', 'ttl' => '7207', 'distance' => '0'],
                            ['record_id' => 'rec2', 'type' => 'TXT', 'host' => 'managed.test', 'value' => 'v=spf1 -all', 'ttl' => '3600', 'distance' => '0'],
                        ],
                    ],
                    default => ['code' => '300', 'detail' => 'success'],
                };
            }

            return Http::response(['request' => ['operation' => $operation], 'reply' => $reply]);
        });
    }

    private function makeDomain(User $owner): Domain
    {
        return Domain::create([
            'user_id' => $owner->id,
            'name' => 'managed.test',
            'tld' => 'test',
            'status' => 'active',
            'registrar' => 'namesilo',
            'registrar_order_id' => 'managed.test',
            'registered_at' => now()->subYear(),
            'expires_at' => now()->addDays(20),
        ]);
    }

    public function test_customer_manages_dns_nameservers_lock_privacy_auto_renew_and_transfer_code(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
        ]);

        $this->fakeNameSilo();

        $owner = $this->makeUser();
        $other = $this->makeUser();
        $domain = $this->makeDomain($owner);

        // Another customer cannot open the page or send actions.
        $this->actingAs($other)->get(route('domains.manage', $domain))->assertForbidden();
        $this->actingAs($other)->post(route('domains.lock', $domain), ['action' => 'unlock'])->assertForbidden();

        $this->actingAs($owner);
        $this->get(route('domains.manage', $domain))
            ->assertOk()
            ->assertSee('managed.test')
            ->assertSee('203.0.113.10')
            ->assertSee('ns1.example.test')
            ->assertSee('Locked');

        // Add a DNS record.
        $this->post(route('domains.dns.add', $domain), [
            'rrtype' => 'A',
            'rrhost' => 'api',
            'rrvalue' => '203.0.113.20',
            'rrttl' => '3600',
        ])->assertSessionHasNoErrors();
        $this->assertTrue(session('status') !== null);

        // Update and delete a DNS record.
        $this->patch(route('domains.dns.update', [$domain, 'rec1']), [
            'rrhost' => 'www',
            'rrvalue' => '203.0.113.30',
            'rrttl' => '3600',
        ])->assertSessionHasNoErrors();
        $this->delete(route('domains.dns.delete', [$domain, 'rec1']))->assertSessionHasNoErrors();

        // Nameservers, lock, privacy, auto-renew and transfer code.
        $this->post(route('domains.nameservers', $domain), [
            'ns' => ['NS1.EXAMPLE.TEST', 'NS2.EXAMPLE.TEST'],
        ])->assertSessionHasNoErrors();
        $this->post(route('domains.lock', $domain), ['action' => 'unlock'])->assertSessionHasNoErrors();
        $this->post(route('domains.privacy', $domain), ['action' => 'add'])->assertSessionHasNoErrors();
        $this->post(route('domains.auto-renew', $domain), ['action' => 'on'])->assertSessionHasNoErrors();
        $this->post(route('domains.auth-code', $domain))->assertSessionHasNoErrors();

        // Less than two nameservers is refused before the API call.
        $this->post(route('domains.nameservers', $domain), ['ns' => ['ns1.example.test']])->assertSessionHasErrors('ns');

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/dnsAddRecord')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['domain'] ?? '') === 'managed.test'
                && ($query['rrtype'] ?? '') === 'A'
                && ($query['rrhost'] ?? '') === 'api'
                && ($query['rrvalue'] ?? '') === '203.0.113.20'
                && ($query['rrttl'] ?? '') === '3600';
        });
        Http::assertSent(fn ($request) => str_contains($request->url(), '/dnsUpdateRecord')
            && str_contains($request->url(), 'rrid=rec1')
            && str_contains($request->url(), 'rrvalue=203.0.113.30'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/dnsDeleteRecord') && str_contains($request->url(), 'rrid=rec1'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/changeNameServers')
            && str_contains($request->url(), 'ns1=ns1.example.test')
            && str_contains($request->url(), 'ns2=ns2.example.test'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/domainUnlock'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/addPrivacy'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/addAutoRenewal'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/retrieveAuthCode'));
    }

    public function test_paid_domain_renewal_calls_namesilo_and_failure_stays_pending_for_retry(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
        ]);

        $succeed = true;

        Http::fake(function ($request) use (&$succeed) {
            if (str_contains($request->url(), '/renewDomain')) {
                return Http::response([
                    'request' => ['operation' => 'renewDomain'],
                    'reply' => $succeed
                        ? ['code' => '300', 'detail' => 'success', 'domain' => 'renewal.test']
                        : ['code' => '110', 'detail' => 'Insufficient account funds'],
                ]);
            }

            return Http::response(['request' => [], 'reply' => ['code' => '300', 'detail' => 'success']]);
        });

        $owner = $this->makeUser();

        $makeDomain = fn (string $name) => Domain::create([
            'user_id' => $owner->id,
            'name' => $name,
            'tld' => 'com',
            'status' => 'active',
            'registrar' => 'namesilo',
            'registrar_order_id' => $name,
            'registered_at' => now()->subYear(),
            'expires_at' => now()->addDays(10),
        ]);

        $domain = $makeDomain('renewal.com');

        $this->actingAs($owner);
        $this->post(route('renewals.domain', $domain))->assertRedirect();
        $invoice = Invoice::latest('id')->first();
        $this->assertNotNull($invoice);

        $payments = app(InvoicePayment::class);
        $result = $payments->markPaid($invoice);
        $order = Order::where('domain', 'renewal.com')->where('type', 'domain')->latest('id')->first();

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('active', $order->fresh()->status);
        $this->assertSame(now()->addDays(10)->addYear()->toDateString(), $domain->fresh()->expires_at->toDateString());
        $this->assertSame(1, $result['renewals'] + $result['activated']);
        Http::assertSent(fn ($request) => str_contains($request->url(), '/renewDomain')
            && str_contains($request->url(), 'domain=renewal.com')
            && str_contains($request->url(), 'years=1'));

        // Registrar failure: invoice stays paid, the renewal order stays pending, and a retry works.
        $succeed = false;
        $failedDomain = $makeDomain('retry.com');
        $this->post(route('renewals.domain', $failedDomain))->assertRedirect();
        $failedInvoice = Invoice::latest('id')->first();

        $failedResult = $payments->markPaid($failedInvoice);
        $failedOrder = Order::where('domain', 'retry.com')->where('type', 'domain')->latest('id')->first();

        $this->assertSame('paid', $failedInvoice->fresh()->status);
        $this->assertSame('pending', $failedOrder->fresh()->status);
        $this->assertStringContainsString('still pending', implode(' ', $failedResult['notes']));
        $this->assertSame(now()->addDays(10)->toDateString(), $failedDomain->fresh()->expires_at->toDateString());

        $succeed = true;
        $retry = $payments->retryPending($failedInvoice);

        $this->assertSame(1, $retry['activated']);
        $this->assertSame('active', $failedOrder->fresh()->status);
        $this->assertSame(now()->addDays(10)->addYear()->toDateString(), $failedDomain->fresh()->expires_at->toDateString());
    }
}
