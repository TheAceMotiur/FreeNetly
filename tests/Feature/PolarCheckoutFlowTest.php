<?php

namespace Tests\Feature;

use App\Models\DomainTld;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PolarCheckoutFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        config([
            'polar.access_token' => 'polar-test-token',
            'polar.environment' => 'sandbox',
            'polar.product_id' => 'prod_default',
        ]);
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

    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Starter',
            'tagline' => 'Small plan',
            'price' => 10.00,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
        ], $attributes));
    }

    private function fakePolarCheckout(string $id, string $url): void
    {
        Http::fake([
            'https://sandbox-api.polar.sh/v1/checkouts/*' => Http::response(['id' => $id, 'url' => $url], 201),
        ]);
    }

    public function test_hosting_checkout_goes_straight_to_polar(): void
    {
        $this->fakePolarCheckout('chk_host', 'https://sandbox.polar.sh/checkout/chk_host');

        $user = $this->makeUser();
        $plan = $this->makePlan(['price' => 10.00, 'polar_product_id' => 'prod_starter']);

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $plan), ['domain' => 'polar-shop.test'])->assertRedirect();

        $this->post(route('cart.place'))
            ->assertRedirect('https://sandbox.polar.sh/checkout/chk_host');

        $invoice = Invoice::latest('id')->firstOrFail();

        $this->assertSame('chk_host', $invoice->polar_checkout_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(10.00, (float) $invoice->amount);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://sandbox-api.polar.sh/v1/checkouts/'
            && $request['prices']['prod_starter'][0]['price_amount'] === 1000
            && $request['metadata']['invoice_id'] === (string) $invoice->id);
    }

    public function test_domain_checkout_goes_straight_to_polar(): void
    {
        $this->fakePolarCheckout('chk_domain', 'https://sandbox.polar.sh/checkout/chk_domain');

        DomainTld::create([
            'tld' => 'com',
            'registration_cost' => 10.00,
            'renewal_cost' => 12.00,
            'transfer_cost' => 10.00,
            'price' => 12.00,
            'renewal_price' => 14.00,
            'transfer_price' => 12.00,
            'label' => 'Domain extension',
            'is_highlight' => false,
            'is_custom_price' => false,
            'is_active' => true,
            'sort_order' => 1,
            'imported_at' => now(),
        ]);

        $user = $this->makeUser();

        $this->actingAs($user);
        $this->post(route('cart.domains.add'), ['name' => 'mynewdomain', 'tld' => 'com'])->assertRedirect();

        $this->post(route('cart.place'), [
            'contact_name' => 'Domain Buyer',
            'contact_email' => 'buyer@example.test',
            'contact_address' => '1 Main Street',
            'contact_city' => 'London',
            'contact_state' => 'London',
            'contact_postal_code' => 'SW1A 1AA',
            'contact_country' => 'GB',
            'contact_phone_cc' => '44',
            'contact_phone' => '1234567890',
        ])->assertRedirect('https://sandbox.polar.sh/checkout/chk_domain');

        $invoice = Invoice::latest('id')->firstOrFail();


        $this->assertSame('chk_domain', $invoice->polar_checkout_id);
        $this->assertSame(12.00, (float) $invoice->amount);
        $this->assertDatabaseHas('orders', ['invoice_id' => $invoice->id, 'type' => 'domain', 'status' => 'pending']);
        $this->assertDatabaseHas('domains', ['name' => 'mynewdomain.com', 'status' => 'pending']);

        // The default Polar product pays invoices that have no hosting plan.
        Http::assertSent(fn ($request) => $request->url() === 'https://sandbox-api.polar.sh/v1/checkouts/'
            && $request['prices']['prod_default'][0]['price_amount'] === 1200);
    }

    public function test_hosting_upgrade_goes_straight_to_polar(): void
    {
        $this->fakePolarCheckout('chk_upgrade', 'https://sandbox.polar.sh/checkout/chk_upgrade');

        $user = $this->makeUser();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 5.00, 'polar_product_id' => 'prod_starter']);
        $pro = $this->makePlan(['name' => 'Pro', 'price' => 20.00, 'polar_product_id' => 'prod_pro', 'sort_order' => 1]);

        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $starter->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'upgrade.test',
            'amount' => 5.00,
            'status' => 'active',
            'renews_at' => now()->addDays(15),
        ]);

        $this->actingAs($user);
        $this->post(route('hosting.change.apply', $order), ['plan_id' => $pro->id])
            ->assertRedirect('https://sandbox.polar.sh/checkout/chk_upgrade');

        $invoice = Invoice::latest('id')->firstOrFail();

        $this->assertSame('chk_upgrade', $invoice->polar_checkout_id);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertGreaterThan(0, (float) $invoice->amount);
        $this->assertSame($order->id, (int) $invoice->orders()->firstOrFail()->meta['target_id']);

        // The checkout uses the product of the new plan.
        Http::assertSent(fn ($request) => $request->url() === 'https://sandbox-api.polar.sh/v1/checkouts/'
            && array_key_exists('prod_pro', (array) $request['prices']));
    }

    public function test_checkout_returns_to_the_invoice_when_polar_fails(): void
    {
        Http::fake([
            'https://sandbox-api.polar.sh/v1/checkouts/*' => Http::response(['detail' => 'Polar is down'], 500),
        ]);

        $user = $this->makeUser();
        $plan = $this->makePlan(['price' => 10.00]);

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $plan), ['domain' => 'fallback.test']);

        $response = $this->post(route('cart.place'));
        $invoice = Invoice::latest('id')->firstOrFail();

        $response->assertRedirect(route('invoices.show', $invoice))
            ->assertSessionHas('error');

        $this->assertNull($invoice->polar_checkout_id);
        $this->assertSame('unpaid', $invoice->status);
    }

    public function test_new_paid_plan_gets_a_polar_product_automatically(): void
    {
        Http::fake([
            'https://sandbox-api.polar.sh/v1/products/' => Http::response(['id' => 'prod_business'], 201),
        ]);

        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($admin)->post(route('admin.plans.store'), [
            'name' => 'Business',
            'tagline' => 'For teams',
            'price' => '25',
            'features' => "20 GB disk\nFree email",
            'whm_package' => 'business',
            'sort_order' => 2,
            'is_active' => '1',
        ])->assertRedirect(route('admin.plans.index'))
            ->assertSessionHas('status', 'Plan created. A monthly Polar product was created and linked, so customers can pay for it.');

        $plan = HostingPlan::where('name', 'Business')->firstOrFail();

        $this->assertSame('prod_business', $plan->polar_product_id);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && $request->url() === 'https://sandbox-api.polar.sh/v1/products/'
            && $request['name'] === 'Business'
            && $request['recurring_interval'] === 'month'
            && $request['prices'][0]['price_amount'] === 2500);
    }

    public function test_new_free_plan_skips_polar_and_a_polar_error_keeps_the_plan(): void
    {
        Http::fake([
            'https://sandbox-api.polar.sh/v1/products/' => Http::response(['detail' => 'Bad token'], 500),
        ]);

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        // Free plan: no Polar call.
        $this->post(route('admin.plans.store'), [
            'name' => 'Free',
            'price' => '0',
            'features' => '1 GB',
            'is_active' => '1',
        ])->assertRedirect(route('admin.plans.index'));

        $this->assertNull(HostingPlan::where('name', 'Free')->firstOrFail()->polar_product_id);
        Http::assertNothingSent();

        // Paid plan: Polar fails. The plan still exists and the admin can retry on the edit page.
        $failed = $this->post(route('admin.plans.store'), [
            'name' => 'Business',
            'price' => '25',
            'features' => '20 GB',
            'is_active' => '1',
        ])->assertSessionHas('error');

        $plan = HostingPlan::where('name', 'Business')->firstOrFail();
        $this->assertNull($plan->polar_product_id);
        $failed->assertRedirect(route('admin.plans.edit', $plan));
    }
}
