<?php

namespace Tests\Feature;

use App\Models\AbandonedCart;
use App\Models\Coupon;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Models\WhmPackage;
use App\Services\InvoicePayment;
use App\Services\PolarReconcile;
use App\Support\Cart;
use App\Support\Dunning;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class MoneyPathsTest extends TestCase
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

    public function test_local_coupon_and_tax_are_applied_at_checkout(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan(['price' => 10.00]);
        $coupon = Coupon::create(['code' => 'SAVE2', 'type' => 'fixed', 'value' => 2, 'is_active' => true, 'used_count' => 0, 'max_uses' => 5]);

        Settings::set('tax_rate', '10');
        Settings::set('tax_label', 'VAT');

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $plan), ['domain' => 'example.com'])->assertRedirect();
        $this->post(route('cart.coupon.apply'), ['code' => 'SAVE2'])->assertSessionHasNoErrors();

        $response = $this->post(route('cart.place'));
        $invoice = Invoice::latest('id')->first();

        $this->assertNotNull($invoice);

        // 10 - 2 = 8; VAT 10% = 0.80; total 8.80
        $this->assertSame('8.80', (string) $invoice->amount);
        $this->assertSame('2.00', (string) $invoice->discount);
        $this->assertSame('0.80', (string) $invoice->tax_amount);
        $this->assertSame('SAVE2', $invoice->coupon_code);
        $this->assertSame(1, $coupon->fresh()->used_count);
        $this->assertSame($user->id, $invoice->user_id);
        $response->assertRedirect(route('invoices.show', $invoice));
    }

    public function test_restricted_polar_promo_discounts_only_the_eligible_plan(): void
    {
        config(['polar.access_token' => 'test-token', 'polar.environment' => 'sandbox']);

        $eligible = $this->makePlan(['name' => 'Pro', 'price' => 20.00, 'polar_product_id' => 'prod_pro']);
        $other = $this->makePlan(['name' => 'Basic', 'price' => 10.00, 'polar_product_id' => 'prod_basic']);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/v1/discounts')) {
                return Http::response(['items' => [[
                    'id' => 'disc_1',
                    'code' => 'PRO50',
                    'type' => 'percentage',
                    'basis_points' => 5000,
                    'products' => [['id' => 'prod_pro', 'name' => 'Pro']],
                    'redemptions_count' => 0,
                    'max_redemptions' => null,
                ]]]);
            }

            return Http::response([], 404);
        });

        // Only the Basic plan is in the cart: the Pro-only code is refused.
        $this->post(route('cart.plans.add', $other), ['domain' => 'basic.com'])->assertRedirect();
        $this->post(route('cart.coupon.apply'), ['code' => 'PRO50'])->assertSessionHasErrors('code');

        // Add the Pro plan: the code applies to its $20 only (50% = $10 off).
        $this->post(route('cart.plans.add', $eligible), ['domain' => 'pro.com'])->assertRedirect();
        $this->post(route('cart.coupon.apply'), ['code' => 'PRO50'])->assertSessionHasNoErrors();

        $this->assertSame(30.0, Cart::subtotal());
        $this->assertSame(10.0, Cart::discount());
        $this->assertSame(20.0, Cart::total());
    }

    public function test_polar_webhook_marks_invoice_and_orders_paid(): void
    {
        $secret = 'whsec_'.base64_encode('test-secret');
        config(['polar.access_token' => 'test-token', 'polar.webhook_secret' => $secret, 'polar.environment' => 'sandbox']);

        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-WEB-1',
            'amount' => 12.99,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
        ]);
        $order = Order::create([
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'type' => 'domain',
            'item_name' => 'example.net',
            'domain' => 'example.net',
            'amount' => 12.99,
            'status' => 'pending',
            'meta' => ['years' => 1],
        ]);
        Domain::create(['user_id' => $user->id, 'order_id' => $order->id, 'name' => 'example.net', 'tld' => 'net', 'status' => 'pending']);

        $payload = json_encode([
            'type' => 'order.paid',
            'data' => [
                'id' => 'ord_test_1',
                'checkout_id' => 'chk_test_1',
                'metadata' => ['invoice_id' => (string) $invoice->id],
            ],
        ]);

        $webhookId = 'msg_test_1';
        $timestamp = (string) time();
        $key = base64_decode(substr($secret, 6));
        $signature = 'v1,'.base64_encode(hash_hmac('sha256', $webhookId.'.'.$timestamp.'.'.$payload, $key, true));

        $this->call('POST', '/webhooks/polar', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_WEBHOOK_ID' => $webhookId,
            'HTTP_WEBHOOK_TIMESTAMP' => $timestamp,
            'HTTP_WEBHOOK_SIGNATURE' => $signature,
        ], $payload)->assertStatus(202);

        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('polar', $invoice->fresh()->payment_method);
        $this->assertSame('ord_test_1', $invoice->fresh()->payment_reference);
        $this->assertSame('active', $order->fresh()->status);
        $this->assertSame('active', Domain::where('name', 'example.net')->first()->status);
    }

    public function test_staff_login_is_password_only_by_default_and_roles_are_limited(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $support = $this->makeUser(['role' => 'support']);

        // Two-step login is off by default, also for admin and staff.
        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($admin);
        $this->get(route('admin.settings.index'))->assertOk();

        $this->post('/logout');

        // Staff can turn the email code on in Profile. Then it is required.
        $this->actingAs($admin)->put(route('profile.two-factor'), ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertTrue($admin->fresh()->two_factor_login);
        $this->post('/logout');

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])->assertRedirect(route('login.code'));
        $this->assertGuest();

        // Put a known code in place, as if the customer read the email.
        $admin->forceFill(['two_factor_code' => Hash::make('123456'), 'two_factor_expires_at' => now()->addMinutes(10)])->save();

        $this->post('/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post('/login/code', ['code' => '123456'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($admin);

        $this->post('/logout');

        // Support staff can open tickets but not settings or invoices.
        $this->actingAs($support)->get(route('admin.tickets.index'))->assertOk();
        $this->actingAs($support)->get(route('admin.settings.index'))->assertForbidden();
        $this->actingAs($support)->get(route('admin.invoices.index'))->assertForbidden();
    }

    public function test_renewal_email_link_creates_a_renewal_invoice_with_tax(): void
    {
        Settings::set('tax_rate', '10');
        Settings::set('tax_label', 'VAT');

        $owner = $this->makeUser();
        $other = $this->makeUser();

        $domain = Domain::create([
            'user_id' => $owner->id,
            'name' => 'renew-me.com',
            'tld' => 'com',
            'status' => 'active',
            'registered_at' => now()->subYear(),
            'expires_at' => now()->addDays(5),
        ]);

        $url = URL::temporarySignedRoute('renewals.quick', now()->addDays(7), ['type' => 'domain', 'id' => $domain->id]);

        // Another customer cannot use the link.
        $this->actingAs($other)->get($url)->assertForbidden();

        $response = $this->actingAs($owner)->get($url);
        $invoice = Invoice::latest('id')->first();

        $this->assertNotNull($invoice);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame(round(12.99 + 1.30, 2), round((float) $invoice->amount, 2));
        $this->assertSame('1.30', (string) $invoice->tax_amount);
        $response->assertRedirect(route('invoices.show', $invoice));
    }

    public function test_reconcile_marks_invoice_paid_when_polar_checkout_succeeded(): void
    {
        config(['polar.access_token' => 'test-token', 'polar.environment' => 'sandbox']);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/v1/checkouts/chk_9')) {
                return Http::response(['id' => 'chk_9', 'status' => 'succeeded']);
            }

            if (str_contains($request->url(), '/v1/orders')) {
                return Http::response(['items' => [['id' => 'ord_9', 'status' => 'paid']]]);
            }

            return Http::response([], 404);
        });

        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-REC-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
            'polar_checkout_id' => 'chk_9',
        ]);

        $paidNow = app(PolarReconcile::class)->reconcileInvoice($invoice);
        $invoice->refresh();

        $this->assertTrue($paidNow);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('polar', $invoice->payment_method);
        $this->assertSame('ord_9', $invoice->payment_reference);
    }

    public function test_guest_can_check_out_and_gets_an_account(): void
    {
        $plan = $this->makePlan(['price' => 10.00]);
        Settings::set('tax_rate', '10');

        $this->post(route('cart.plans.add', $plan), ['domain' => 'guest.com'])->assertRedirect();

        $response = $this->post(route('cart.place'), [
            'name' => 'Guest Person',
            'email' => 'guest@example.test',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ]);

        $user = User::where('email', 'guest@example.test')->first();
        $invoice = Invoice::latest('id')->first();

        $this->assertNotNull($user);
        $this->assertNotNull($invoice);
        $this->assertAuthenticatedAs($user);
        $this->assertSame($user->id, $invoice->user_id);
        $this->assertSame('11.00', (string) $invoice->amount);
        $this->assertSame('1.00', (string) $invoice->tax_amount);
        $response->assertRedirect(route('invoices.show', $invoice));
    }

    public function test_referral_reward_adds_account_credit_for_the_referrer(): void
    {
        $referrer = $this->makeUser(['referral_code' => 'FRIEND01']);
        $friend = $this->makeUser(['referred_by' => $referrer->id]);

        $invoice = Invoice::create([
            'user_id' => $friend->id,
            'number' => 'INV-REF-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
        ]);

        app(InvoicePayment::class)->markPaid($invoice, 'other', 'test');

        $this->assertNotNull($friend->fresh()->referral_rewarded_at);
        $this->assertSame('5.00', (string) $referrer->fresh()->credit_balance);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $referrer->id,
            'amount' => 5.00,
            'type' => 'referral',
            'referred_user_id' => $friend->id,
        ]);
        $this->assertSame(0, Coupon::where('code', 'like', 'REF-%')->count());
        Mail::assertSent(\App\Mail\ReferralReward::class, fn ($mail) => $mail->hasTo($referrer->email) && $mail->amount === 5.0);
    }

    public function test_dunning_sends_one_notice_per_stage(): void
    {
        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-DUN-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->subDays(4)->toDateString(),
        ]);

        // Day 4 overdue: the day 3 stage is sent once.
        $this->assertSame(1, Dunning::run()['reminded']);
        $this->assertSame(3, (int) $invoice->fresh()->dunning_stage);

        // Nothing new on the same day.
        $this->assertSame(0, Dunning::run()['reminded']);
    }

    public function test_saved_cart_restores_from_signed_link_and_sends_one_email(): void
    {
        $plan = $this->makePlan(['price' => 10.00]);

        $this->post(route('cart.plans.add', $plan), ['domain' => 'saved.com'])->assertRedirect();
        $this->post(route('cart.save'), ['email' => 'saver@example.test'])->assertSessionHasNoErrors();

        $row = AbandonedCart::first();
        $this->assertNotNull($row);

        // Pretend the cart was saved two hours ago.
        $row->forceFill(['updated_at' => now()->subHours(2)])->save();

        $this->artisan('carts:remind')->assertSuccessful();
        $this->assertNotNull($row->fresh()->reminded_at);

        // A fresh browser has no cart until the signed link opens.
        $this->flushSession();
        $this->assertCount(0, Cart::all()['plans']);

        $url = URL::temporarySignedRoute('cart.restore', now()->addDay(), ['token' => $row->token]);
        $this->get($url)->assertRedirect(route('cart.index'));
        $this->assertCount(1, Cart::all()['plans']);
    }

    public function test_free_plan_checkout_is_paid_at_once_and_needs_no_renewal(): void
    {
        $user = $this->makeUser();
        $free = $this->makePlan([
            'name' => 'Free',
            'price' => 0,
            'features' => ['1 GB NVMe storage', 'No email accounts'],
            'whm_package' => 'free',
        ]);

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $free), ['domain' => 'free-site.com'])->assertRedirect();
        $response = $this->post(route('cart.place'));

        $invoice = Invoice::latest('id')->first();
        $order = Order::latest('id')->first();

        $this->assertSame('0.00', (string) $invoice->amount);
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('free-site.com', $order->domain);
        $this->assertNull($order->renews_at);
        $response->assertRedirect(route('invoices.show', $invoice));

        // Free hosting orders get no renewal reminder, even with a near date.
        $order->update(['status' => 'active', 'renews_at' => now()->addDays(3)]);
        $this->assertCount(0, \App\Support\RenewalReminders::due()['orders']);

        // The dashboard shows the free plan without a Renew button or Webmail.
        \App\Models\HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '101',
            'username' => 'freesite1',
            'domain' => 'free-site.com',
            'package' => 'free',
            'status' => 'active',
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Free plan')
            ->assertSee('Upgrade plan')
            ->assertDontSee("action=\"'.route('renewals.order', $order).'\"", false)
            ->assertDontSee('>Webmail</button>', false);
    }

    public function test_free_plan_order_is_active_right_after_checkout_when_the_panel_creates_it(): void
    {
        $user = $this->makeUser();
        $free = $this->makePlan(['name' => 'Free', 'price' => 0, 'whm_package' => 'free']);

        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake(function ($request) use ($user) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => []]);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'POST') {
                return Http::response(['data' => [
                    'id' => 9,
                    'domain' => 'free-site.com',
                    'username' => 'freesite1234',
                    'name' => 'freesite1234',
                    'email' => $user->email,
                    'package' => ['id' => 1, 'name' => 'free'],
                ]], 201);
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $free), ['domain' => 'free-site.com'])->assertRedirect();
        $this->post(route('cart.place'))->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $order = Order::latest('id')->first();

        $this->assertSame('paid', $invoice->status);
        $this->assertSame('active', $order->status);
        $this->assertNull($order->renews_at);
        $this->assertDatabaseHas('hosting_accounts', ['remote_id' => '9', 'domain' => 'free-site.com', 'package' => 'free']);
    }

    public function test_free_plan_order_shows_the_panel_reason_when_the_token_cannot_create_accounts(): void
    {
        $user = $this->makeUser();
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $free = $this->makePlan(['name' => 'Free', 'price' => 0, 'whm_package' => 'free']);

        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => []]);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'POST') {
                return Http::response(['message' => 'This token does not have the permission: Accounts: write.'], 403);
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $free), ['domain' => 'free-site.com'])->assertRedirect();
        $response = $this->post(route('cart.place'));

        $invoice = Invoice::latest('id')->first();
        $order = Order::latest('id')->first();

        // The invoice is paid, but the panel refused the account. The order waits for a retry.
        $this->assertSame('paid', $invoice->status);
        $this->assertSame('pending', $order->status);
        $response->assertSessionHas('status', fn ($text) => str_contains($text, 'still setting up your service'));
        $this->assertStringContainsString('Accounts: write', (string) ($order->meta['last_error']['message'] ?? ''));

        // The admin order list tells the admin why the order is still pending.
        $this->actingAs($admin)->get(route('admin.orders.index'))
            ->assertOk()
            ->assertSee('Activation failed:')
            ->assertSee('Accounts: write');
    }

    public function test_free_plan_order_uses_a_tagged_email_when_the_panel_already_uses_the_email(): void
    {
        $user = $this->makeUser();
        $free = $this->makePlan(['name' => 'Free', 'price' => 0, 'whm_package' => 'free']);

        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        $emails = [];

        Http::fake(function ($request) use (&$emails) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => []]);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'POST') {
                $email = (string) $request['email'];
                $emails[] = $email;

                if (! str_contains($email, '+')) {
                    return Http::response(['message' => 'The email has already been taken.'], 422);
                }

                return Http::response(['data' => [
                    'id' => 10,
                    'domain' => 'free-site.com',
                    'username' => (string) $request['username'],
                    'name' => (string) $request['username'],
                    'email' => $email,
                    'package' => ['id' => 1, 'name' => 'free'],
                ]], 201);
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $free), ['domain' => 'free-site.com'])->assertRedirect();
        $this->post(route('cart.place'))->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $order = Order::latest('id')->first();

        $this->assertSame('paid', $invoice->status);
        $this->assertSame('active', $order->status);

        // First try uses the customer email. The retry adds a tag before the @.
        $this->assertCount(2, $emails);
        $this->assertSame($user->email, $emails[0]);
        $this->assertStringStartsWith(explode('@', $user->email)[0].'+', $emails[1]);
        $this->assertStringEndsWith('@example.test', $emails[1]);
        $this->assertDatabaseHas('hosting_accounts', ['remote_id' => '10', 'package' => 'free']);
    }

    public function test_paid_upgrade_changes_the_panel_package_when_the_panel_api_has_no_route(): void
    {
        $user = $this->makeUser();
        $free = $this->makePlan(['name' => 'Free', 'price' => 0, 'whm_package' => 'free']);
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 4.99, 'whm_package' => 'starter', 'polar_product_id' => 'prod_starter', 'sort_order' => 1]);

        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);
        WhmPackage::create(['name' => 'starter', 'remote_id' => '2']);

        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $free->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'upgrade.test',
            'amount' => 0,
            'status' => 'active',
            'renews_at' => now()->addDays(15),
        ]);

        HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '55',
            'username' => 'upgrade1',
            'domain' => 'upgrade.test',
            'package' => 'free',
            'status' => 'active',
        ]);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response(['metadata' => ['result' => 0, 'reason' => 'not found']], 404);
            }

            if ($path === '/api/v1/accounts') {
                // The old panel has no package API: the account list confirms the web change.
                return Http::response(['data' => [[
                    'id' => 55,
                    'domain' => 'upgrade.test',
                    'username' => 'upgrade1',
                    'name' => 'upgrade1',
                    'email' => 'x@example.test',
                    'package_id' => 2,
                    'package' => ['id' => 2, 'name' => 'starter'],
                    'suspended_at' => null,
                ]]]);
            }

            if ($path === '/login') {
                return Http::response('<html><head><meta name="csrf-token" content="login-csrf"></head><body>Sign in</body></html>');
            }

            if ($path === '/accounts') {
                return Http::response('<html><head><meta name="csrf-token" content="accounts-csrf"></head><body>Accounts</body></html>');
            }

            if ($path === '/accounts/55/package' && $request->method() === 'POST') {
                return Http::response('<html><body>The package is changed.</body></html>');
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('hosting.change.apply', $order), ['plan_id' => $starter->id])->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('unpaid', $invoice->status);
        $this->assertSame($free->id, $order->fresh()->hosting_plan_id);

        app(InvoicePayment::class)->markPaid($invoice, 'polar', 'test-ref');

        $this->assertSame($starter->id, $order->fresh()->hosting_plan_id);
        $this->assertSame('starter', HostingAccount::where('remote_id', '55')->first()->package);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && parse_url($request->url(), PHP_URL_PATH) === '/accounts/55/package'
            && (int) $request['package_id'] === 2
            && $request['_token'] === 'accounts-csrf');

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/login')
            && $request['email'] === 'root');
    }

    public function test_failed_panel_package_change_keeps_the_new_plan_and_logs_the_problem(): void
    {
        $user = $this->makeUser();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 4.99, 'whm_package' => 'starter', 'polar_product_id' => 'prod_starter']);
        $pro = $this->makePlan(['name' => 'Pro', 'price' => 12.99, 'whm_package' => 'pro', 'sort_order' => 1]);

        WhmPackage::create(['name' => 'starter', 'remote_id' => '2']);
        WhmPackage::create(['name' => 'pro', 'remote_id' => '3']);

        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $starter->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'blocked.test',
            'amount' => 4.99,
            'status' => 'active',
            'renews_at' => now()->addDays(20),
        ]);

        HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '77',
            'username' => 'blocked1',
            'domain' => 'blocked.test',
            'package' => 'starter',
            'status' => 'active',
        ]);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response(['metadata' => ['result' => 0, 'reason' => 'not found']], 404);
            }

            if ($path === '/api/v1/accounts') {
                // The panel keeps the old package: it refused the change.
                return Http::response(['data' => [[
                    'id' => 77,
                    'domain' => 'blocked.test',
                    'username' => 'blocked1',
                    'name' => 'blocked1',
                    'email' => 'x@example.test',
                    'package_id' => 2,
                    'package' => ['id' => 2, 'name' => 'starter'],
                    'suspended_at' => null,
                ]]]);
            }

            if ($path === '/login') {
                return Http::response('<html><head><meta name="csrf-token" content="login-csrf"></head><body>Sign in</body></html>');
            }

            if ($path === '/accounts') {
                return Http::response('<html><head><meta name="csrf-token" content="accounts-csrf"></head><body>Accounts</body></html>');
            }

            if ($path === '/accounts/77/package' && $request->method() === 'POST') {
                return Http::response('<html><body>The account uses more resources than the pro package allows.</body></html>');
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('hosting.change.apply', $order), ['plan_id' => $pro->id])->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        app(InvoicePayment::class)->markPaid($invoice, 'polar', 'test-ref');

        // The paid plan change stays; the panel package stays on the old plan.
        $this->assertSame($pro->id, $order->fresh()->hosting_plan_id);
        $this->assertSame('starter', HostingAccount::where('remote_id', '77')->first()->package);
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.plan_package_failed']);
    }

    public function test_paid_upgrade_changes_the_panel_package_through_the_panel_api(): void
    {
        $user = $this->makeUser();
        $free = $this->makePlan(['name' => 'Free', 'price' => 0, 'whm_package' => 'free']);
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 4.99, 'whm_package' => 'starter', 'polar_product_id' => 'prod_starter', 'sort_order' => 1]);

        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);
        WhmPackage::create(['name' => 'starter', 'remote_id' => '2']);

        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $free->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'api-upgrade.test',
            'amount' => 0,
            'status' => 'active',
            'renews_at' => now()->addDays(15),
        ]);

        HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '56',
            'username' => 'apiupgrade1',
            'domain' => 'api-upgrade.test',
            'package' => 'free',
            'status' => 'active',
        ]);

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response(['metadata' => ['result' => 0, 'reason' => 'not found']], 404);
            }

            if ($path === '/api/v1/accounts/56/package' && $request->method() === 'POST') {
                return Http::response([
                    'message' => 'The package of api-upgrade.test is changed to Starter.',
                    'data' => ['id' => 56, 'domain' => 'api-upgrade.test', 'package_id' => 2, 'package' => ['id' => 2, 'name' => 'Starter']],
                ]);
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('hosting.change.apply', $order), ['plan_id' => $starter->id])->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        app(InvoicePayment::class)->markPaid($invoice, 'polar', 'test-ref');

        $this->assertSame($starter->id, $order->fresh()->hosting_plan_id);
        // The local record takes the package name from the panel reply.
        $this->assertSame('Starter', HostingAccount::where('remote_id', '56')->first()->package);
        $this->assertDatabaseHas('activity_logs', ['action' => 'order.plan_package']);

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/v1/accounts/56/package')
            && (int) $request['package_id'] === 2
            && $request->hasHeader('Authorization', 'Bearer fn_test_token'));

        Http::assertNotSent(fn ($request) => str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/login'));
        Http::assertNotSent(fn ($request) => $request->method() === 'POST'
            && parse_url($request->url(), PHP_URL_PATH) === '/accounts/56/package');
        Http::assertNotSent(fn ($request) => str_ends_with((string) parse_url($request->url(), PHP_URL_PATH), '/api/v1/accounts'));
    }
}
