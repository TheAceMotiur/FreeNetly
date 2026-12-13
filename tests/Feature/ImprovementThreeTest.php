<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Website;
use App\Services\DiskQuota;
use App\Services\MailDelivery;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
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

    public function test_the_alert_says_when_the_disk_quota_is_off(): void
    {
        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->andReturn(['tools' => true, 'active' => false]);
        $this->app->instance(DiskQuota::class, $quota);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringContainsString('The disk quota is off', $this->alertText());
    }

    public function test_the_alert_says_when_the_backup_check_failed(): void
    {
        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->andReturn(['tools' => true, 'active' => true]);
        $this->app->instance(DiskQuota::class, $quota);

        $mail = Mockery::mock(MailDelivery::class);
        $mail->shouldReceive('queueCount')->andReturn(0);
        $this->app->instance(MailDelivery::class, $mail);

        Cache::put('panel.backup_check', [
            'at' => now()->toIso8601String(),
            'ok' => false,
            'text' => 'The archive is broken.',
        ]);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringContainsString('The backup check failed: The archive is broken.', $this->alertText());
    }

    public function test_the_alert_says_when_the_mail_queue_is_long(): void
    {
        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->andReturn(['tools' => true, 'active' => true]);
        $this->app->instance(DiskQuota::class, $quota);

        $mail = Mockery::mock(MailDelivery::class);
        $mail->shouldReceive('queueCount')->andReturn(120);
        $this->app->instance(MailDelivery::class, $mail);

        Cache::put('panel.backup_check', ['at' => now()->toIso8601String(), 'ok' => true, 'text' => 'ok']);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringContainsString('The mail queue holds 120 messages', $this->alertText());
    }

    /**
     * The alert cache holds a list of level and text pairs.
     */
    private function alertText(): string
    {
        $cached = (array) Cache::get('panel.alerts');

        return collect($cached['items'] ?? [])->pluck('text')->implode(' ');
    }
}
