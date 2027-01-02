<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SharedBillingApiTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = 'test-billing-key';

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
        config(['billing.api_key' => self::KEY]);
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

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'external_ref' => 'FN-20270102-ABC123',
            'customer' => ['name' => 'OneNetly Buyer', 'email' => 'buyer@example.test'],
            'items' => [
                ['description' => 'OneNetly Pro monthly', 'amount' => 19.00],
                ['description' => 'Extra IP pack', 'amount' => 5.00],
            ],
            'tax_rate' => 10,
            'notes' => 'License order from OneNetly Billing.',
        ], $overrides);
    }

    public function test_billing_api_is_closed_until_a_key_is_made(): void
    {
        config(['billing.api_key' => '']);

        $this->getJson('/api/v1/billing/ping')->assertStatus(503);
    }

    public function test_billing_api_rejects_a_wrong_key(): void
    {
        $this->withToken('wrong-key')->getJson('/api/v1/billing/ping')->assertStatus(401);
        $this->getJson('/api/v1/billing/ping')->assertStatus(401);
    }

    public function test_billing_api_works_with_the_shared_key(): void
    {
        $this->withToken(self::KEY)->getJson('/api/v1/billing/ping')
            ->assertOk()
            ->assertJsonPath('data.ok', true)
            ->assertJsonPath('data.app', 'FreeNetly');
    }

    public function test_billing_api_creates_one_invoice_per_external_ref(): void
    {
        $response = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('created', true)
            ->assertJsonPath('data.status', 'unpaid')
            ->assertJsonPath('data.external_ref', 'FN-20270102-ABC123')
            ->assertJsonPath('data.customer.email', 'buyer@example.test')
            ->assertJsonPath('data.subtotal', 24)
            ->assertJsonPath('data.tax_amount', 2.4)
            ->assertJsonPath('data.amount', 26.4)
            ->assertJsonPath('data.items.0.description', 'OneNetly Pro monthly');

        $invoice = Invoice::with('user')->firstOrFail();

        $this->assertSame('FN-20270102-ABC123', $invoice->external_ref);
        $this->assertSame('buyer@example.test', $invoice->user->email);
        $this->assertSame('OneNetly Buyer', $invoice->user->name);
        $this->assertStringStartsWith('INV-', $invoice->number);

        $again = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload());

        $again->assertOk()
            ->assertJsonPath('created', false)
            ->assertJsonPath('data.number', $invoice->number);

        $this->assertSame(1, Invoice::where('external_ref', 'FN-20270102-ABC123')->count());
        $this->assertSame(1, User::where('email', 'buyer@example.test')->count());
    }

    public function test_billing_api_uses_an_existing_customer_by_email(): void
    {
        $user = $this->makeUser(['email' => 'buyer@example.test', 'name' => 'Old Name']);

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated();

        $invoice = Invoice::firstOrFail();
        $this->assertSame($user->id, $invoice->user_id);
        $this->assertSame(1, User::where('email', 'buyer@example.test')->count());
    }

    public function test_billing_api_finds_an_invoice_by_number_or_external_ref(): void
    {
        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->json('data.number');

        $this->withToken(self::KEY)->getJson('/api/v1/billing/invoices/FN-20270102-ABC123')
            ->assertOk()
            ->assertJsonPath('data.number', $number);

        $this->withToken(self::KEY)->getJson('/api/v1/billing/invoices/'.$number)
            ->assertOk()
            ->assertJsonPath('data.external_ref', 'FN-20270102-ABC123');

        $this->withToken(self::KEY)->getJson('/api/v1/billing/invoices?email=buyer@example.test')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withToken(self::KEY)->getJson('/api/v1/billing/invoices/missing-ref')->assertNotFound();
    }

    public function test_billing_api_marks_an_invoice_paid_once(): void
    {
        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->json('data.number');

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/paid', [
            'method' => 'polar',
            'reference' => 'polar-order-123',
        ])->assertOk()
            ->assertJsonPath('already', false)
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.payment_method', 'polar')
            ->assertJsonPath('data.payment_reference', 'polar-order-123');

        $invoice = Invoice::where('number', $number)->firstOrFail();
        $this->assertNotNull($invoice->paid_at);

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/FN-20270102-ABC123/paid', [
            'method' => 'polar',
            'reference' => 'polar-order-123',
        ])->assertOk()
            ->assertJsonPath('already', true)
            ->assertJsonPath('data.status', 'paid');

        $this->assertSame('polar', $invoice->fresh()->payment_method);
    }

    public function test_billing_api_starts_a_polar_checkout_for_an_unpaid_invoice(): void
    {
        config([
            'polar.access_token' => 'polar-test-token',
            'polar.environment' => 'sandbox',
            'polar.product_id' => 'prod_default',
        ]);

        Http::fake([
            'https://sandbox-api.polar.sh/v1/checkouts/*' => Http::response([
                'id' => 'chk_123',
                'url' => 'https://sandbox.polar.sh/checkout/chk_123',
            ], 201),
        ]);

        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.payable', true)
            ->json('data.number');

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/checkout', [
            'success_url' => 'https://onenetly.com/orders/FN-20270102-ABC123',
            'return_url' => 'https://onenetly.com/orders/FN-20270102-ABC123',
        ])->assertOk()
            ->assertJsonPath('checkout_url', 'https://sandbox.polar.sh/checkout/chk_123')
            ->assertJsonPath('data.status', 'unpaid');

        $invoice = Invoice::where('number', $number)->firstOrFail();
        $this->assertSame('chk_123', $invoice->polar_checkout_id);

        Http::assertSent(function ($request) {
            return $request->url() === 'https://sandbox-api.polar.sh/v1/checkouts/'
                && $request['prices']['prod_default'][0]['price_amount'] === 2640
                && $request['metadata']['invoice_id'] === (string) Invoice::firstOrFail()->id;
        });

        // A paid invoice has no checkout link.
        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/paid', ['method' => 'polar'])->assertOk();
        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/checkout')->assertStatus(409);
    }

    public function test_billing_api_checkout_needs_polar_setup(): void
    {
        config([
            'polar.access_token' => '',
            'polar.product_id' => '',
        ]);

        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->assertJsonPath('data.payable', false)
            ->json('data.number');

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/checkout')
            ->assertStatus(422)
            ->assertJsonPath('message', 'Polar is not set up. Add the Polar access token in Admin → Integrations.');
    }

    public function test_billing_ping_reports_when_polar_is_ready(): void
    {
        config(['polar.access_token' => '', 'polar.product_id' => '']);
        $this->withToken(self::KEY)->getJson('/api/v1/billing/ping')->assertOk()->assertJsonPath('data.polar', false);

        config(['polar.access_token' => 'polar-test-token', 'polar.product_id' => 'prod_default']);
        $this->withToken(self::KEY)->getJson('/api/v1/billing/ping')->assertOk()->assertJsonPath('data.polar', true);
    }

    public function test_billing_api_cancels_an_unpaid_invoice_and_rejects_locked_states(): void
    {
        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->json('data.number');

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/cancel')
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');

        $invoice = Invoice::where('number', $number)->firstOrFail();
        $this->assertNotNull($invoice->cancelled_at);

        // A cancelled invoice cannot be paid again.
        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$number.'/paid', [
            'method' => 'polar',
        ])->assertStatus(409);

        // A paid invoice cannot be cancelled.
        $paidNumber = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload([
            'external_ref' => 'FN-20270102-PAID01',
        ]))->assertCreated()->json('data.number');

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$paidNumber.'/paid', [
            'method' => 'card',
        ])->assertOk();

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices/'.$paidNumber.'/cancel')->assertStatus(409);
    }

    public function test_billing_api_validates_the_request(): void
    {
        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', [
            'external_ref' => '',
            'customer' => ['email' => 'not-an-email'],
            'items' => [],
        ])->assertStatus(422)
            ->assertJsonValidationErrors(['external_ref', 'customer.email', 'items']);

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload([
            'tax_rate' => 60,
        ]))->assertStatus(422)->assertJsonValidationErrors(['tax_rate']);

        $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload([
            'items' => [['description' => 'Bad', 'amount' => 0]],
        ]))->assertStatus(422)->assertJsonValidationErrors(['items.0.amount']);
    }

    public function test_billing_invoice_shows_its_items_on_the_customer_page_and_pdf(): void
    {
        $number = $this->withToken(self::KEY)->postJson('/api/v1/billing/invoices', $this->payload())
            ->assertCreated()
            ->json('data.number');

        $invoice = Invoice::with('user')->where('number', $number)->firstOrFail();

        $this->actingAs($invoice->user)
            ->get(route('invoices.show', $invoice))
            ->assertOk()
            ->assertSee('OneNetly Pro monthly')
            ->assertSee('Extra IP pack')
            ->assertSee('$26.40');

        $pdf = $this->actingAs($invoice->user)->get(route('invoices.pdf', $invoice))->assertOk();
        $this->assertStringContainsString('OneNetly Pro monthly', (string) $pdf->getContent());
    }

    public function test_admin_can_create_a_shared_billing_key(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($admin)->get(route('admin.integrations.index'))
            ->assertOk()
            ->assertSee('Shared billing API')
            ->assertSee('/api/v1/billing');

        $response = $this->actingAs($admin)->post(route('admin.integrations.billing.key'));
        $response->assertRedirect()->assertSessionHas('new_billing_key');

        $key = (string) session('new_billing_key');
        $this->assertStringStartsWith('fnb_', $key);
        $this->assertSame($key, Settings::get('billing_api_key'));

        // The new key works for the API at once.
        $this->withToken($key)->getJson('/api/v1/billing/ping')->assertOk();

        // The page shows the new key one time.
        $this->actingAs($admin)->get(route('admin.integrations.index'))
            ->assertOk()
            ->assertSee($key)
            ->assertSee('Ready');
    }
}
