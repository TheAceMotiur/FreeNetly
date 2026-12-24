<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\PanelSetting;
use App\Models\User;
use App\Services\BillingLicense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LicenseTest extends TestCase
{
    use RefreshDatabase;

    private const BILLING_URL = 'https://freenetly.com';

    private function requireLicense(string $ip = '203.0.113.10'): void
    {
        config([
            'panel.license_required' => true,
            'panel.dns_ip' => $ip,
            'panel.license_check_minutes' => 60,
            'panel.license_grace_hours' => 72,
            'panel.trial_days' => 0,
        ]);
    }

    private function activatedResponse(array $overrides = []): array
    {
        return array_merge([
            'activated' => true,
            'reason' => null,
            'license_key' => 'FNET-TEST-0001',
            'status' => 'active',
            'plan' => 'Pro',
            'plan_slug' => 'pro',
            'expires_at' => now()->addMonth()->toIso8601String(),
            'max_ips' => 5,
            'allows_api' => true,
            'allows_reseller' => true,
            'activated_ips' => ['203.0.113.10'],
            'activations' => [],
            'features' => [],
        ], $overrides);
    }

    private function activate(User $user): void
    {
        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/activate' => Http::response($this->activatedResponse()),
        ]);

        $this->actingAs($user)
            ->post('/license', [
                'license_key' => 'FNET-TEST-0001',
            ])
            ->assertRedirect(route('dashboard'));
    }

    private function ageStatus(int $hours): void
    {
        $status = json_decode((string) PanelSetting::get('license.status'), true);
        $status['checked_at'] = now()->subHours($hours)->toIso8601String();
        PanelSetting::put('license.status', json_encode($status));
    }

    private function setLastValidAt(int $hours): void
    {
        $status = json_decode((string) PanelSetting::get('license.status'), true);
        $status['last_valid_at'] = now()->subHours($hours)->toIso8601String();
        $status['checked_at'] = now()->subHours($hours)->toIso8601String();
        PanelSetting::put('license.status', json_encode($status));
    }

    public function test_the_panel_is_locked_without_a_license(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->get('/')->assertRedirect(route('license.show'));
        $this->actingAs($user)->get('/admin')->assertRedirect(route('license.show'));
        $this->actingAs($user)->get('/users')->assertRedirect(route('license.show'));

        $this->actingAs($user)->get(route('license.show'))
            ->assertOk()
            ->assertSee('License details')
            ->assertSee('Activate a license')
            ->assertSee('Enter a license key');
    }

    public function test_activation_saves_the_key_and_unlocks_the_panel(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'admin']);

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/activate' => Http::response($this->activatedResponse()),
        ]);

        $this->actingAs($user)
            ->post('/license', [
                'license_key' => 'FNET-TEST-0001',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->url() === self::BILLING_URL.'/api/v1/licenses/activate'
            && $request['license_key'] === 'FNET-TEST-0001'
            && $request['ip'] === '203.0.113.10');

        $this->assertDatabaseHas('panel_settings', ['key' => 'license.key', 'value' => 'FNET-TEST-0001']);

        $this->actingAs($user)->get('/')->assertOk();
        $this->actingAs($user)->get('/licenses-not-a-page')->assertNotFound();
        $this->actingAs($user)->get(route('license.show'))->assertOk()->assertSee('Pro')->assertSee('Active');
    }

    public function test_a_bad_key_keeps_the_panel_locked(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'operator']);

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/activate' => Http::response(['activated' => false, 'reason' => 'not_found'], 422),
        ]);

        $this->actingAs($user)
            ->from('/license')
            ->post('/license', [
                'license_key' => 'FNET-WRONG-0000',
            ])
            ->assertRedirect('/license')
            ->assertSessionHas('error', 'No license has this key. Check the key and try again.');

        $this->actingAs($user)->get('/')->assertRedirect(route('license.show'));
        $this->actingAs($user)->get(route('license.show'))->assertOk()->assertSee('Locked');
    }

    public function test_a_revoked_license_blocks_the_panel_at_the_next_check(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'admin']);

        $this->activate($user);
        $this->ageStatus(2);

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/validate' => Http::response(['valid' => false, 'reason' => 'revoked']),
        ]);

        $this->actingAs($user)->get('/')
            ->assertRedirect(route('license.show'))
            ->assertSessionHas('error', 'This license is revoked. Contact support or buy a new plan.');

        $this->actingAs($user)->get(route('license.show'))->assertOk()->assertSee('Locked');
    }

    public function test_the_panel_works_in_the_grace_period_when_billing_is_offline(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'admin']);

        $this->activate($user);
        $this->setLastValidAt(2);

        Http::fake(function () {
            throw new ConnectionException('Connection timed out.');
        });

        $this->actingAs($user)->get('/')->assertOk();
        $this->assertSame('billing_unreachable', app(BillingLicense::class)->state()['reason']);

        $this->setLastValidAt(100);

        $this->actingAs($user)->get('/')
            ->assertRedirect(route('license.show'))
            ->assertSessionHas('error', 'The billing server cannot be reached. The panel is locked until the license can be checked.');
    }

    public function test_the_api_is_blocked_without_a_license(): void
    {
        $this->requireLicense();
        $admin = User::factory()->create(['role' => 'admin']);
        [, $plain] = ApiToken::issue($admin, 'test');

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/sites')
            ->assertForbidden()
            ->assertJsonPath('reason', 'no_key');

        $this->activate($admin);

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/sites')
            ->assertOk();
    }

    public function test_the_api_and_reseller_need_the_pro_plan(): void
    {
        $this->requireLicense();
        $admin = User::factory()->create(['role' => 'admin']);
        [, $plain] = ApiToken::issue($admin, 'test');

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/activate' => Http::response($this->activatedResponse([
                'plan' => 'Free',
                'plan_slug' => 'free',
                'max_ips' => 1,
                'allows_api' => false,
                'allows_reseller' => false,
            ])),
        ]);

        $this->actingAs($admin)
            ->post('/license', ['license_key' => 'FNET-FREE-0001'])
            ->assertRedirect(route('dashboard'));

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/sites')
            ->assertForbidden()
            ->assertJsonPath('reason', 'pro_required');

        $this->actingAs($admin)->get('/api-tokens')->assertForbidden()->assertSee('Manage FTP');
        $this->actingAs($admin)->get('/admin/api')->assertForbidden()
            ->assertSee('WHM menu')->assertDontSee('Manage FTP');
        $this->actingAs($admin)->get('/admin/resellers')->assertForbidden()
            ->assertSee('WHM menu')->assertDontSee('Manage FTP');

        $this->actingAs($admin)->get(route('license.show'))
            ->assertOk()
            ->assertSee('Free')
            ->assertSee('Pro plan only')
            ->assertSee('See the Pro plan');
    }

    public function test_a_pro_license_opens_the_api_and_reseller_routes(): void
    {
        $this->requireLicense();
        $admin = User::factory()->create(['role' => 'admin']);
        $this->activate($admin);

        $this->actingAs($admin)->get('/api-tokens')->assertOk();
        $this->actingAs($admin)->get('/admin/api')->assertOk();
        $this->actingAs($admin)->get('/admin/resellers')->assertOk();
        $this->actingAs($admin)->get(route('license.show'))
            ->assertOk()
            ->assertSee('Included');
    }

    public function test_the_license_page_can_refresh_the_check(): void
    {
        $this->requireLicense();
        $user = User::factory()->create(['role' => 'admin']);

        $this->activate($user);

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/validate' => Http::response([
                'valid' => true,
                'reason' => null,
                ...$this->activatedResponse(),
            ]),
        ]);

        $this->actingAs($user)
            ->post(route('license.check'))
            ->assertRedirect(route('license.show'))
            ->assertSessionHas('status', 'The license is valid. This server IP is activated.');

        Http::assertSent(fn ($request) => $request->url() === self::BILLING_URL.'/api/v1/licenses/validate');
    }

    public function test_the_panel_is_open_without_a_license_when_the_check_is_off(): void
    {
        config(['panel.license_required' => false, 'panel.license_key' => '']);
        $user = User::factory()->create(['role' => 'operator']);

        $this->actingAs($user)->get('/')->assertOk();
        $this->actingAs($user)->get(route('license.show'))->assertOk()->assertSee('License details');
    }

    public function test_a_new_install_uses_the_fourteen_day_trial_then_locks(): void
    {
        $this->requireLicense();
        config(['panel.trial_days' => 14]);
        $user = User::factory()->create(['role' => 'admin']);

        $this->actingAs($user)->get('/')
            ->assertOk()
            ->assertSee('Trial: 14 days left.');

        $state = app(BillingLicense::class)->state();
        $this->assertTrue($state['allowed']);
        $this->assertTrue($state['trial']['active']);
        $this->assertSame(14, $state['trial']['days_left']);
        $this->assertNotNull(PanelSetting::get('license.trial_started_at'));

        $this->actingAs($user)->get(route('license.show'))
            ->assertOk()
            ->assertSee('Trial')
            ->assertSee('days left');

        PanelSetting::put('license.trial_started_at', now()->subDays(15)->toIso8601String());

        $this->actingAs($user)->get('/')
            ->assertRedirect(route('license.show'))
            ->assertSessionHas('error', 'The 14-day trial has ended. Enter a license key to use the panel.');

        $this->assertSame('trial_expired', app(BillingLicense::class)->state()['reason']);
    }

    public function test_the_trial_locks_the_api_after_it_ends(): void
    {
        $this->requireLicense();
        config(['panel.trial_days' => 14]);
        PanelSetting::put('license.trial_started_at', now()->subDays(15)->toIso8601String());
        $admin = User::factory()->create(['role' => 'admin']);
        [, $plain] = ApiToken::issue($admin, 'test');

        $this->withHeader('Authorization', 'Bearer '.$plain)
            ->getJson('/api/v1/sites')
            ->assertForbidden()
            ->assertJsonPath('reason', 'trial_expired');
    }

    public function test_the_trial_command_starts_the_clock_only_once(): void
    {
        config(['panel.license_required' => true, 'panel.trial_days' => 14, 'panel.license_key' => '']);

        $this->artisan('panel:trial-start')->assertSuccessful();
        $first = (string) PanelSetting::get('license.trial_started_at');
        $this->assertNotSame('', $first);

        $this->artisan('panel:trial-start')->assertSuccessful();
        $this->assertSame($first, (string) PanelSetting::get('license.trial_started_at'));

        $this->artisan('panel:trial-start', ['--restart' => true])->assertSuccessful();
        $this->assertNotSame('', (string) PanelSetting::get('license.trial_started_at'));
    }

    public function test_a_license_key_is_checked_before_the_trial(): void
    {
        $this->requireLicense();
        config(['panel.trial_days' => 14]);
        $user = User::factory()->create(['role' => 'admin']);
        PanelSetting::put('license.key', 'FNET-WRONG-0001');

        Http::fake([
            self::BILLING_URL.'/api/v1/licenses/validate' => Http::response(['valid' => false, 'reason' => 'not_found']),
        ]);

        $this->actingAs($user)->get('/')->assertRedirect(route('license.show'));
        $this->assertSame('not_found', app(BillingLicense::class)->state()['reason']);
    }

    public function test_the_installer_writes_the_license_and_trial_settings(): void
    {
        $script = (string) file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('PANEL_TRIAL_DAYS', $script);
        $this->assertStringContainsString('PANEL_LICENSE_REQUIRED', $script);
        $this->assertStringContainsString('PANEL_LICENSE_KEY', $script);
        $this->assertStringContainsString('panel:trial-start', $script);
    }
}
