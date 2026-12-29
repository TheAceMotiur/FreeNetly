<?php

namespace Tests\Feature;

use App\Mail\HostingReady;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Models\User;
use App\Models\WhmPackage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class HostingAccountControlsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();

        config([
            'freenetly.url' => 'https://panel.test',
            'freenetly.username' => 'root',
            'freenetly.password' => 'panel-pass',
            'freenetly.token' => 'fn_test_token',
            'freenetly.insecure' => false,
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

    private function fakePanel(): void
    {
        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            return match (true) {
                $path === '/api/v1/accounts/9/details' => Http::response(['data' => [
                    'id' => 9,
                    'domain' => 'example.test',
                    'username' => 'example1234',
                    'disk_used' => '12 MB',
                    'disk_limit' => '1 GB',
                    'disk_percent' => 1,
                    'sites' => [['domain' => 'example.test', 'php_version' => '8.3', 'https' => true]],
                    'databases' => [['name' => 'app_db', 'username' => 'app_u']],
                    'mailboxes' => [['email' => 'hi@example.test', 'quota_mb' => 256, 'active' => true]],
                ]]),
                $path === '/api/v1/accounts/9/login-link' => Http::response(['data' => ['url' => 'https://panel.test:2083/login-link?token=abc']]),
                $path === '/api/v1/accounts/9/package' => Http::response([
                    'message' => 'The package is changed.',
                    'data' => ['id' => 9, 'package' => ['id' => 2, 'name' => 'pro']],
                ]),
                $path === '/api/v1/accounts/9/password' => Http::response([
                    'message' => 'A new password is sent to the customer.',
                    'data' => ['id' => 9, 'email_sent' => true],
                ]),
                $path === '/api/v1/accounts/9/reset-link' => Http::response(['data' => ['url' => 'https://panel.test:2083/reset-password/token']]),
                $path === '/api/v1/accounts/9/suspend', $path === '/api/v1/accounts/9/resume' => Http::response(['message' => 'Done.']),
                $path === '/api/v1/accounts/9' && $request->method() === 'DELETE' => Http::response(['message' => 'The account is removed.']),
                default => Http::response('', 404),
            };
        });
    }

    private function makeAccount(User $user, array $attributes = []): HostingAccount
    {
        return HostingAccount::create(array_merge([
            'user_id' => $user->id,
            'remote_id' => '9',
            'username' => 'example1234',
            'domain' => 'example.test',
            'package' => 'starter',
            'status' => 'active',
        ], $attributes));
    }

    public function test_activation_sends_the_panel_login_details_by_email(): void
    {
        $user = $this->makeUser();
        $free = HostingPlan::create([
            'name' => 'Free',
            'tagline' => 'Small plan',
            'price' => 0,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
            'whm_package' => 'free',
        ]);
        WhmPackage::create(['name' => 'free', 'remote_id' => '1']);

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
                    'username' => 'freesi',
                    'name' => 'Test Customer',
                    'email' => $user->email,
                    'package' => ['id' => 1, 'name' => 'free'],
                ]], 201);
            }

            return Http::response('', 404);
        });

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $free), ['domain' => 'free-site.com'])->assertRedirect();
        $this->post(route('cart.place'))->assertRedirect();

        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/v1/accounts')
            && $request['username'] === 'freesi');

        $this->assertDatabaseHas('hosting_accounts', [
            'remote_id' => '9',
            'domain' => 'free-site.com',
            'username' => 'freesi',
        ]);

        Mail::assertSent(HostingReady::class, function (HostingReady $mail) {
            return $mail->account->domain === 'free-site.com'
                && $mail->account->username === 'freesi'
                && $mail->password !== ''
                && $mail->loginUrl === 'https://panel.test:2083';
        });
    }

    public function test_saved_panel_usernames_sync_from_the_panel_without_renaming(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $customer = $this->makeUser();
        $account = $this->makeAccount($customer, ['username' => 'Motiur Rahman']);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => [[
                    'id' => 9,
                    'domain' => 'example.test',
                    'username' => 'ainetly1234',
                    'name' => 'Motiur Rahman',
                ]]]);
            }

            return Http::response('', 404);
        });

        $this->actingAs($admin)
            ->get(route('admin.hosting-accounts.index'))
            ->assertOk()
            ->assertSee('ainetly1234')
            ->assertDontSee('Motiur Rahman</td>', false);

        $this->assertSame('ainetly1234', $account->fresh()->username);
        Http::assertNotSent(fn ($request) => in_array($request->method(), ['PUT', 'PATCH', 'DELETE'], true));
    }

    public function test_customer_dashboard_shows_panel_username_disk_use_and_login_help(): void
    {
        $customer = $this->makeUser();
        $this->makeAccount($customer, ['username' => 'Motiur Rahman']);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);

            if (str_contains($path, '/json-api/')) {
                return Http::response('<html>Not found</html>', 404);
            }

            if ($path === '/api/v1/accounts' && $request->method() === 'GET') {
                return Http::response(['data' => [[
                    'id' => 9,
                    'domain' => 'example.test',
                    'username' => 'example1234',
                    'name' => 'Motiur Rahman',
                    'package' => 'starter',
                    'disk_used' => '512 MB',
                    'disk_limit' => '1 GB',
                ]]]);
            }

            return Http::response('', 404);
        });

        $this->actingAs($customer)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('example1234')
            ->assertDontSee('Motiur Rahman')
            ->assertSee('starter')
            ->assertSee('512 MB / 1 GB')
            ->assertSee('50% used')
            ->assertSee('https://panel.test:2083')
            ->assertSee('Forgot password');
    }

    public function test_admin_sees_details_and_runs_account_controls(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $customer = $this->makeUser();
        $account = $this->makeAccount($customer);
        WhmPackage::create(['name' => 'starter', 'remote_id' => '1']);
        WhmPackage::create(['name' => 'pro', 'remote_id' => '2']);

        $this->fakePanel();
        $this->actingAs($admin);

        $this->get(route('admin.hosting-accounts.show', $account))
            ->assertOk()
            ->assertSee('example.test')
            ->assertSee('app_db')
            ->assertSee('hi@example.test');

        $this->get(route('admin.hosting-accounts.index'))
            ->assertOk()
            ->assertSee('Open panel')
            ->assertSee('New password')
            ->assertSee('Reset link')
            ->assertSee('Run on ticked accounts');

        $this->post(route('admin.hosting-accounts.login', [$account, 'panel']))
            ->assertRedirect('https://panel.test:2083/login-link?token=abc');

        $this->post(route('admin.hosting-accounts.password', $account))
            ->assertSessionHas('status', 'A new password is sent to the customer.');

        $this->post(route('admin.hosting-accounts.reset-link', $account))
            ->assertSessionHas('reset_link', 'https://panel.test:2083/reset-password/token');

        $this->post(route('admin.hosting-accounts.package', $account), ['package' => 'pro'])
            ->assertSessionHas('status');
        $this->assertSame('pro', $account->fresh()->package);

        $this->post(route('admin.hosting-accounts.bulk'), ['action' => 'suspend', 'ids' => [$account->id]])
            ->assertSessionHas('status');
        $this->assertSame('suspended', $account->fresh()->status);

        $this->post(route('admin.hosting-accounts.terminate', $account), ['delete_files' => '1'])
            ->assertRedirect(route('admin.hosting-accounts.index'));
        $this->assertDatabaseMissing('hosting_accounts', ['id' => $account->id]);
    }
}
