<?php

namespace Tests\Feature;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Models\Server;
use App\Models\ServerGroup;
use App\Models\User;
use App\Models\WhmPackage;
use App\Services\HostingProvisioner;
use App\Services\ServerAllocator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class ServerQuotaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();

        config([
            'app.key' => 'base64:'.base64_encode(random_bytes(32)),
            'freenetly.url' => '',
            'freenetly.username' => '',
            'freenetly.password' => '',
            'freenetly.token' => '',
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

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makeServer(?ServerGroup $group = null, array $attributes = []): Server
    {
        return Server::create(array_merge([
            'server_group_id' => $group?->id,
            'name' => 'Server '.Str::random(4),
            'driver' => 'freenetly',
            'base_url' => 'https://'.Str::lower(Str::random(6)).'.test',
            'username' => null,
            'token' => 'fn_'.Str::random(12),
            'is_active' => true,
            'priority' => 0,
            'max_accounts' => null,
        ], $attributes));
    }

    private function makeAccount(Server $server, string $remoteId, string $domain, string $status = 'active'): HostingAccount
    {
        return HostingAccount::create([
            'server_id' => $server->id,
            'remote_id' => $remoteId,
            'username' => 'u'.$remoteId,
            'domain' => $domain,
            'package' => 'starter',
            'status' => $status,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Starter',
            'tagline' => 'Small plan',
            'price' => 0,
            'features' => ['1 website'],
            'is_active' => true,
            'sort_order' => 0,
            'whm_package' => 'starter',
        ], $attributes));
    }

    public function test_allocator_spreads_accounts_over_all_servers_and_enforces_server_and_group_quotas(): void
    {
        $group = ServerGroup::create(['name' => 'EU', 'max_accounts' => 3, 'is_active' => true]);
        $first = $this->makeServer($group, ['name' => 'A', 'max_accounts' => 1]);
        $second = $this->makeServer($group, ['name' => 'B']);
        $allocator = app(ServerAllocator::class);

        // Both empty: the first server (priority, then id) gets the account.
        $this->assertSame($first->id, $allocator->choose()->id);

        // First server is full: the next account goes to the second server.
        $this->makeAccount($first, 'a1', 'one.test');
        $this->assertSame($second->id, $allocator->choose()->id);

        $this->makeAccount($second, 'b1', 'two.test');
        $this->assertSame($second->id, $allocator->choose()->id);

        // A suspended account does not count toward the quota.
        $this->makeAccount($first, 'a2', 'suspended.test', 'suspended');

        $this->makeAccount($second, 'b2', 'three.test');

        // Group quota 3 is reached.
        $plan = $this->makePlan(['server_group_id' => $group->id]);
        $this->expectException(IntegrationException::class);
        $this->expectExceptionMessage('reached its quota of 3');
        $allocator->choose($plan);
    }

    public function test_plan_with_a_server_group_uses_only_that_group_and_skips_full_groups(): void
    {
        $smallGroup = ServerGroup::create(['name' => 'Small', 'max_accounts' => 1, 'is_active' => true]);
        $openGroup = ServerGroup::create(['name' => 'Open', 'max_accounts' => null, 'is_active' => true]);
        $smallServer = $this->makeServer($smallGroup);
        $openServer = $this->makeServer($openGroup);
        $this->makeAccount($smallServer, 's1', 'full.test');

        $smallPlan = $this->makePlan(['name' => 'Small plan', 'server_group_id' => $smallGroup->id]);
        $openPlan = $this->makePlan(['name' => 'Open plan', 'server_group_id' => $openGroup->id]);
        $allocator = app(ServerAllocator::class);

        $this->assertSame($openServer->id, $allocator->choose($openPlan)->id);

        try {
            $allocator->choose($smallPlan);
            $this->fail('A full server group must not take new accounts.');
        } catch (IntegrationException $exception) {
            $this->assertStringContainsString('reached its quota of 1', $exception->getMessage());
        }

        // A plan with no group takes an open server, never the full group one.
        $this->assertSame($openServer->id, $allocator->choose($this->makePlan(['name' => 'Any plan']))->id);
    }

    public function test_provisioning_creates_the_account_on_the_chosen_server_with_its_own_package(): void
    {
        $group = ServerGroup::create(['name' => 'Pool', 'max_accounts' => null, 'is_active' => true]);
        $fullServer = $this->makeServer($group, ['name' => 'Full', 'base_url' => 'https://full.test', 'max_accounts' => 1]);
        $openServer = $this->makeServer($group, ['name' => 'Open', 'base_url' => 'https://open.test']);
        $this->makeAccount($fullServer, '1', 'old.test');

        // The package id is different on each server.
        WhmPackage::create(['server_id' => $fullServer->id, 'name' => 'starter', 'remote_id' => '3']);
        WhmPackage::create(['server_id' => $openServer->id, 'name' => 'starter', 'remote_id' => '7']);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if ($request->url() === 'https://open.test/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => []]);
            }

            if ($request->url() === 'https://open.test/api/v1/accounts' && $request->method() === 'POST') {
                return Http::response(['data' => [
                    'id' => 55,
                    'domain' => 'new-site.com',
                    'username' => $request['username'],
                    'email' => $request['email'],
                    'package' => ['id' => 7, 'name' => 'starter'],
                ]], 201);
            }

            return Http::response('', 404);
        });

        $customer = $this->makeUser();
        $plan = $this->makePlan(['server_group_id' => $group->id]);
        $order = Order::create([
            'user_id' => $customer->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'domain' => 'new-site.com',
            'item_name' => 'Starter',
            'amount' => 0,
            'status' => 'pending',
        ]);

        $result = app(HostingProvisioner::class)->ensureActive($order);

        $this->assertSame('created', $result['status']);
        $this->assertSame($openServer->id, $result['server_id']);
        $this->assertDatabaseHas('hosting_accounts', [
            'domain' => 'new-site.com',
            'server_id' => $openServer->id,
            'remote_id' => '55',
            'username' => $result['username'],
        ]);

        Http::assertSent(fn ($request) => $request->url() === 'https://open.test/api/v1/accounts'
            && $request->method() === 'POST'
            && (int) $request['package_id'] === 7);
        // The full server only got the account list read, never a create call.
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://full.test/') && $request->method() === 'POST');
    }

    public function test_provisioning_stops_with_a_clear_reason_when_the_group_quota_is_full(): void
    {
        $group = ServerGroup::create(['name' => 'Full group', 'max_accounts' => 1, 'is_active' => true]);
        $server = $this->makeServer($group);
        $this->makeAccount($server, '1', 'taken.test');

        // Looking for an existing account for the domain asks the server once.
        Http::fake([
            'https://'.$this->hostOf($server).'/api/v1/accounts' => Http::response(['data' => []]),
        ]);

        $customer = $this->makeUser();
        $plan = $this->makePlan(['server_group_id' => $group->id]);
        $order = Order::create([
            'user_id' => $customer->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'domain' => 'blocked-site.com',
            'item_name' => 'Starter',
            'amount' => 0,
            'status' => 'pending',
        ]);

        $result = app(HostingProvisioner::class)->ensureActive($order);

        $this->assertSame('no_capacity', $result['status']);
        $this->assertStringContainsString('reached its quota of 1', $result['message']);
        $this->assertDatabaseMissing('hosting_accounts', ['domain' => 'blocked-site.com']);
        Http::assertNotSent(fn ($request) => $request->method() === 'POST');
    }

    private function hostOf(Server $server): string
    {
        return (string) parse_url($server->base_url, PHP_URL_HOST);
    }

    public function test_admin_can_manage_server_groups_servers_and_assign_a_group_to_a_plan(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);

        Http::fake([
            'https://manage.test/api/v1/accounts' => Http::response(['data' => []]),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.servers.groups.store'), [
                'name' => 'US servers',
                'description' => 'East coast',
                'max_accounts' => 25,
                'is_active' => '1',
            ])
            ->assertSessionHas('status');

        $group = ServerGroup::firstOrFail();
        $this->assertSame(25, $group->max_accounts);

        $this->actingAs($admin)
            ->post(route('admin.servers.store'), [
                'name' => 'US-1',
                'server_group_id' => $group->id,
                'base_url' => 'https://manage.test',
                'token' => 'fn_secret_token',
                'max_accounts' => 10,
                'priority' => 1,
                'is_active' => '1',
            ])
            ->assertRedirect(route('admin.servers.index'));

        $server = Server::firstOrFail();
        $this->assertSame($group->id, $server->server_group_id);
        $this->assertSame(10, $server->max_accounts);
        $this->assertSame('fn_secret_token', $server->token);

        // Leaving the token empty on edit keeps the saved secret.
        $this->actingAs($admin)
            ->put(route('admin.servers.update', $server), [
                'name' => 'US-1',
                'server_group_id' => $group->id,
                'base_url' => 'https://manage.test',
                'token' => '',
                'max_accounts' => 0,
                'is_active' => '1',
            ])
            ->assertSessionHas('status');

        $server->refresh();
        $this->assertSame('fn_secret_token', $server->token);
        $this->assertNull($server->max_accounts);

        $this->actingAs($admin)
            ->post(route('admin.servers.test', $server))
            ->assertSessionHas('status');

        $this->assertTrue($server->fresh()->last_check_ok);

        $this->actingAs($admin)
            ->get(route('admin.servers.index'))
            ->assertOk()
            ->assertSee('US-1')
            ->assertSee('US servers')
            ->assertSee('no quota');

        // The plan form carries the server group and saves it.
        $plan = $this->makePlan(['name' => 'Pro', 'price' => 8]);

        $this->actingAs($admin)
            ->get(route('admin.plans.edit', $plan))
            ->assertOk()
            ->assertSee('US servers');

        $this->actingAs($admin)
            ->put(route('admin.plans.update', $plan), [
                'name' => 'Pro',
                'tagline' => 'Bigger plan',
                'price' => 8,
                'features' => "5 websites\n10 GB NVMe",
                'whm_package' => 'starter',
                'server_group_id' => $group->id,
                'is_active' => '1',
                'sort_order' => 1,
            ])
            ->assertRedirect(route('admin.plans.index'));

        $this->assertSame($group->id, $plan->fresh()->server_group_id);

        // A server that still holds accounts cannot be deleted.
        $this->makeAccount($server, '9', 'live.test');

        $this->actingAs($admin)
            ->delete(route('admin.servers.destroy', $server))
            ->assertSessionHas('error');
        $this->assertDatabaseHas('servers', ['id' => $server->id]);
    }
}
