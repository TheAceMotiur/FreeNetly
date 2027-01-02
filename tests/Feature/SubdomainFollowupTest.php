<?php

namespace Tests\Feature;

use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Models\SubdomainReport;
use App\Models\User;
use App\Services\SubdomainHealth;
use App\Support\Cart;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubdomainFollowupTest extends TestCase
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Free',
            'tagline' => 'Small plan',
            'price' => 0,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
            'whm_package' => 'free',
        ], $attributes));
    }

    private function makeSubdomainOrder(User $user, string $domain, string $status = 'active'): Order
    {
        return Order::create([
            'user_id' => $user->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => $domain,
            'amount' => 0,
            'status' => $status,
            'meta' => ['billing' => 'monthly', 'subdomain' => true, 'ip' => '203.0.113.7'],
        ]);
    }

    public function test_free_subdomain_needs_a_verified_account_and_respects_the_limit(): void
    {
        $plan = $this->makePlan();
        $paid = $this->makePlan(['name' => 'Paid', 'price' => 10]);

        // Guest: no free subdomain.
        $this->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'guesthome', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'Log in and verify'));

        $this->assertSame([], Cart::all()['plans']);

        // Account with an unverified email: no free subdomain.
        $unverified = $this->makeUser(['email_verified_at' => null]);

        $this->actingAs($unverified)
            ->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'unverified', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'Verify your email'));

        // Verified user: 1 subdomain on the Free plan, more on a paid plan.
        $user = $this->makeUser();

        $this->actingAs($user)
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'firstsite', 'subdomain_base' => 'netly.im'])
            ->assertSessionHasNoErrors();

        $this->actingAs($user)
            ->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'secondsite', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'can have 1 free subdomain'));

        $this->actingAs($user)
            ->post(route('cart.plans.add', $paid), ['subdomain' => 'secondsite', 'subdomain_base' => 'netly.im'])
            ->assertSessionHasNoErrors();

        // A guest can still buy a plan with an own domain.
        auth()->logout();
        Cart::clear();

        $this->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['domain' => 'myown.com'])
            ->assertSessionHas('status');
    }

    public function test_live_name_check_answers_and_suggests_other_names(): void
    {
        $this->getJson(route('subdomains.check', ['label' => 'MyHome', 'base' => 'netly.im']))
            ->assertOk()
            ->assertJson(['ok' => true, 'domain' => 'myhome.netly.im']);

        $other = $this->makeUser();
        $this->makeSubdomainOrder($other, 'taken.netly.im', 'pending');

        $taken = $this->getJson(route('subdomains.check', ['label' => 'taken', 'base' => 'netly.im']))->assertOk();
        $taken->assertJson(['ok' => false]);
        $this->assertStringContainsString('already taken', (string) $taken->json('message'));
        $this->assertNotEmpty($taken->json('suggestions'));

        foreach ((array) $taken->json('suggestions') as $suggestion) {
            $this->assertTrue(Subdomains::checkDomain($suggestion)['ok'], $suggestion.' should be free');
        }

        $this->getJson(route('subdomains.check', ['label' => 'www', 'base' => 'netly.im']))
            ->assertOk()
            ->assertJson(['ok' => false]);

        $this->getJson(route('subdomains.check', ['label' => 'myhome', 'base' => 'example.com']))
            ->assertOk()
            ->assertJson(['ok' => false]);
    }

    public function test_visitor_can_report_a_subdomain_from_the_public_page(): void
    {
        $this->get(route('subdomains.report'))
            ->assertOk()
            ->assertSee('Report a free subdomain');

        $this->get(route('subdomains.rules'))
            ->assertOk()
            ->assertSee('Free subdomain rules');

        $this->post(route('subdomains.report.store'), [
            'domain' => 'https://bad.netly.im/',
            'reason' => 'phishing',
            'details' => 'It copies a bank login page.',
            'reporter_email' => 'visitor@example.test',
        ])->assertSessionHas('status');

        $report = SubdomainReport::firstOrFail();
        $this->assertSame('bad.netly.im', $report->domain);
        $this->assertSame('phishing', $report->reason);
        $this->assertSame('open', $report->status);
        $this->assertNotNull($report->ip);

        // A domain that is not a free subdomain is refused.
        $this->post(route('subdomains.report.store'), [
            'domain' => 'example.com',
            'reason' => 'phishing',
        ])->assertSessionHasErrors('domain');

        $this->assertSame(1, SubdomainReport::count());
    }

    public function test_admin_can_suspend_and_remove_an_abusive_subdomain_and_resolve_reports(): void
    {
        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
        ]);

        Http::fake([
            'https://panel.test/json-api/*' => Http::response(['metadata' => ['result' => 1, 'reason' => 'ok'], 'data' => []]),
            'https://panel.test/api/v1/accounts/abc/suspend' => Http::response(['message' => 'Suspended on panel']),
            'https://panel.test/api/v1/accounts/abc' => Http::response(['message' => 'Removed on panel']),
        ]);

        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $customer = $this->makeUser();
        $order = $this->makeSubdomainOrder($customer, 'abuse.netly.im');
        $account = HostingAccount::create([
            'user_id' => $customer->id,
            'remote_id' => 'abc',
            'username' => 'abuse',
            'domain' => 'abuse.netly.im',
            'package' => 'free',
            'status' => 'active',
        ]);
        $report = SubdomainReport::create([
            'domain' => 'abuse.netly.im',
            'reason' => 'phishing',
            'status' => 'open',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.subdomains.index'))
            ->assertOk()
            ->assertSee('abuse.netly.im')
            ->assertSee('203.0.113.7')
            ->assertSee('Phishing or fake login page');

        $this->actingAs($admin)
            ->post(route('admin.subdomains.suspend', $order))
            ->assertSessionHas('status');

        $this->assertTrue($account->fresh()->isSuspended());

        $this->actingAs($admin)
            ->post(route('admin.subdomains.reports.resolve', $report))
            ->assertSessionHas('status');

        $this->assertSame('resolved', $report->fresh()->status);

        $this->actingAs($admin)
            ->post(route('admin.subdomains.remove', $order))
            ->assertSessionHas('status');

        $this->assertNull(HostingAccount::find($account->id));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertFalse(Subdomains::taken('abuse.netly.im'));

        Http::assertSent(fn ($request) => str_contains($request->url(), 'suspendacct') || str_ends_with($request->url(), '/accounts/abc/suspend'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'removeacct') || ($request->method() === 'DELETE' && str_ends_with($request->url(), '/accounts/abc')));
    }

    public function test_customer_can_rename_move_and_remove_their_own_subdomain(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $order = $this->makeSubdomainOrder($user, 'oldsite.netly.im');
        $account = HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '101',
            'username' => 'oldsite',
            'domain' => 'oldsite.netly.im',
            'package' => 'free',
            'status' => 'active',
        ]);

        // Another customer cannot open or change this account.
        $this->actingAs($other)->get(route('hosting.domain.edit', $account))->assertForbidden();
        $this->actingAs($other)->post(route('hosting.domain.update', $account), ['subdomain' => 'stolen', 'subdomain_base' => 'netly.im'])->assertForbidden();

        $this->actingAs($user)
            ->get(route('hosting.domain.edit', $account))
            ->assertOk()
            ->assertSee('Domain settings')
            ->assertSee('oldsite.netly.im');

        // Rename the free subdomain (the panel is not configured in this test).
        $this->actingAs($user)
            ->post(route('hosting.domain.update', $account), ['subdomain' => 'newsite', 'subdomain_base' => 'netly.im'])
            ->assertRedirect(route('hosting.domain.edit', $account))
            ->assertSessionHas('status');

        $this->assertSame('newsite.netly.im', $account->fresh()->domain);
        $this->assertSame('newsite.netly.im', $order->fresh()->domain);
        $this->assertTrue((bool) ($order->fresh()->meta['subdomain'] ?? false));

        // A reserved name is refused.
        $this->actingAs($user)
            ->from(route('hosting.domain.edit', $account))
            ->post(route('hosting.domain.update', $account), ['subdomain' => 'www', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'is reserved'));

        // Move the subdomain to an own domain.
        $this->actingAs($user)
            ->post(route('hosting.domain.update', $account), ['domain' => 'www.myown.com'])
            ->assertSessionHas('status');

        $this->assertSame('myown.com', $account->fresh()->domain);
        $this->assertSame('myown.com', $order->fresh()->domain);
        $this->assertArrayNotHasKey('subdomain', $order->fresh()->meta ?? []);

        // Move back to a free subdomain.
        $this->actingAs($user)
            ->post(route('hosting.domain.update', $account), ['subdomain' => 'backagain', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('status');

        $this->assertSame('backagain.netly.im', $account->fresh()->domain);

        // Remove the free subdomain: the order is cancelled and the name is free again.
        $this->actingAs($user)
            ->post(route('hosting.domain.remove', $account))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status');

        $this->assertNull(HostingAccount::find($account->id));
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertFalse(Subdomains::taken('backagain.netly.im'));
        $this->assertFalse(Subdomains::taken('oldsite.netly.im'));
    }

    public function test_admin_can_save_limits_and_check_dns_and_ssl_and_create_the_wildcard_record(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);

        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains'), [
                'enabled' => '1',
                'bases' => 'netly.im',
                'hosting_ip' => '66.29.148.193',
                'limit_free' => '2',
                'limit_paid' => '5',
                'spaceship_api_key' => 'sp-test-key',
                'spaceship_api_secret' => 'sp-test-secret',
            ])
            ->assertSessionHas('status');

        $this->assertSame('66.29.148.193', Subdomains::hostingIp());
        $this->assertSame(2, Subdomains::limitFor($this->makePlan()));
        $this->assertSame(5, Subdomains::limitFor($this->makePlan(['name' => 'Paid', 'price' => 10])));

        Http::fake([
            'https://cloudflare-dns.com/dns-query*' => Http::response([
                'Status' => 0,
                'Answer' => [['name' => 'check.netly.im', 'type' => 1, 'data' => '66.29.148.193']],
            ]),
            'https://fncheck-*.netly.im/*' => Http::response('<html>ok</html>', 200),
            'https://spaceship.dev/api/v1/dns/records/netly.im' => Http::response('', 204),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains.check'))
            ->assertSessionHas('subdomain_checks');

        $checks = collect(session('subdomain_checks'));
        $dns = $checks->firstWhere('name', 'DNS and SSL: netly.im');
        $this->assertNotNull($dns);
        $this->assertTrue($dns['ok'], $dns['detail']);
        $this->assertStringContainsString('trusted certificate', $dns['detail']);

        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains.wildcard'))
            ->assertSessionHas('status', fn ($message) => str_contains((string) $message, 'Wildcard A record'));

        Http::assertSent(function ($request) {
            return $request->method() === 'PUT'
                && $request->url() === 'https://spaceship.dev/api/v1/dns/records/netly.im'
                && $request->hasHeader('X-Api-Key', 'sp-test-key')
                && $request->hasHeader('X-Api-Secret', 'sp-test-secret')
                && ($request['items'][0]['type'] ?? '') === 'A'
                && ($request['items'][0]['name'] ?? '') === '*'
                && ($request['items'][0]['address'] ?? '') === '66.29.148.193';
        });
    }

    public function test_dns_check_reports_a_missing_wildcard_record(): void
    {
        Http::fake([
            'https://cloudflare-dns.com/dns-query*' => Http::response(['Status' => 3]),
        ]);

        $result = app(SubdomainHealth::class)->checkBase('netly.im');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('No A record', $result['message']);
    }
}
