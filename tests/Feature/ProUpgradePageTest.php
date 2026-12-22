<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProUpgradePageTest extends TestCase
{
    use RefreshDatabase;

    private function activateFree(User $user): void
    {
        config([
            'panel.license_required' => true,
            'panel.dns_ip' => '203.0.113.10',
            'panel.license_check_minutes' => 60,
            'panel.license_grace_hours' => 72,
            'panel.trial_days' => 0,
        ]);

        Http::fake([
            'https://freenetly.com/api/v1/licenses/activate' => Http::response([
                'activated' => true,
                'reason' => null,
                'license_key' => 'FNET-FREE-0001',
                'status' => 'active',
                'plan' => 'Free',
                'plan_slug' => 'free',
                'expires_at' => null,
                'max_ips' => 1,
                'allows_api' => false,
                'allows_reseller' => false,
                'activated_ips' => ['203.0.113.10'],
                'activations' => [],
                'features' => [],
            ]),
        ]);

        $this->actingAs($user)
            ->post('/license', ['license_key' => 'FNET-FREE-0001'])
            ->assertRedirect(route('dashboard'));
    }

    public function test_free_plan_web_pages_show_the_upgrade_to_pro_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->activateFree($admin);

        $this->actingAs($admin)->get('/api-tokens')
            ->assertForbidden()
            ->assertSee('Pro plan')
            ->assertSee('API access needs the Pro plan')
            ->assertSee('Upgrade to Pro')
            ->assertSee('https://freenetly.com/pricing')
            ->assertDontSee('You do not have access to this page.');

        $this->actingAs($admin)->get('/admin/api')
            ->assertForbidden()
            ->assertSee('API access needs the Pro plan')
            ->assertSee('https://freenetly.com/pricing');

        $this->actingAs($admin)->get('/admin/resellers')
            ->assertForbidden()
            ->assertSee('The reseller system needs the Pro plan')
            ->assertSee('Upgrade to Pro')
            ->assertSee('https://freenetly.com/pricing');

        $this->actingAs($admin)->get('/reseller')
            ->assertForbidden()
            ->assertSee('The reseller system needs the Pro plan')
            ->assertSee('Upgrade to Pro');

        $this->actingAs($admin)
            ->post('/admin/resellers', [])
            ->assertForbidden()
            ->assertSee('The reseller system needs the Pro plan');
    }
}
