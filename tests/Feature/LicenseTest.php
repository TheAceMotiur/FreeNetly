<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\PanelSetting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LicenseTest extends TestCase
{
    use RefreshDatabase;

    private const BILLING_URL = 'https://billing.test';

    private function requireLicense(string $ip = '203.0.113.10'): void
    {
        config([
            'panel.license_required' => true,
            'panel.billing_url' => self::BILLING_URL,
            'panel.billing_api_key' => 'test-api-key',
            'panel.dns_ip' => $ip,
            'panel.license_check_minutes' => 60,
            'panel.license_grace_hours' => 72,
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
                'billing_url' => self::BILLING_URL,
                'api_key' => 'test-api-key',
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
                'billing_url' => self::BILLING_URL,
                'api_key' => 'secret-key',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('status');

        Http::assertSent(fn ($request) => $request->url() === self::BILLING_URL.'/api/v1/licenses/activate'
            && $request['license_key'] === 'FNET-TEST-0001'
            && $request['ip'] === '203.0.113.10'
            && $request->hasHeader('X-API-Key', 'secret-key'));

        $this->assertDatabaseHas('panel_settings', ['key' => 'license.key', 'value' => 'FNET-TEST-0001']);
        $this->assertDatabaseHas('panel_settings', ['key' => 'license.api_key', 'value' => 'secret-key']);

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
                'billing_url' => self::BILLING_URL,
                'api_key' => 'test-api-key',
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
        $this->assertSame('billing_unreachable', app(\App\Services\BillingLicense::class)->state()['reason']);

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
}
