<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImprovementThreeTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user, string $domain = 'example.com', bool $https = true): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'https' => $https,
            'user_id' => $user->id,
        ]);
    }

    public function test_https_only_is_turned_on_and_off(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:force-https', 'example.com', 'on');
        $helper->shouldReceive('run')->once()->with('site:force-https', 'example.com', 'off');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)->post('/websites/'.$site->id.'/https-only')->assertRedirect('/websites');
        $this->assertTrue($site->fresh()->force_https);

        $this->actingAs($user)->post('/websites/'.$site->id.'/https-only')->assertRedirect('/websites');
        $this->assertFalse($site->fresh()->force_https);
    }

    public function test_https_only_needs_a_certificate(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user, 'plain.com', false);

        $this->actingAs($user)->post('/websites/'.$site->id.'/https-only')
            ->assertSessionHas('error', 'Turn HTTPS on before you send every visitor to HTTPS.');

        $this->assertFalse($site->fresh()->force_https);
    }
}
