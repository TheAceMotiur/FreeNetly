<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\DnsZone;
use App\Models\User;
use App\Services\ApacheSites;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ImprovementSixTest extends TestCase
{
    use RefreshDatabase;

    private function zone(): DnsZone
    {
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);
        $zone->records()->create(['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10', 'ttl' => 3600]);

        return $zone;
    }

    private function helper(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->andReturn('The zone is saved.');
        $this->app->instance(PanelHelper::class, $helper);
    }

    public function test_a_dns_record_can_be_edited(): void
    {
        $zone = $this->zone();
        $record = $zone->records()->first();
        $this->helper();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('admin.dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => '203.0.113.99',
                'ttl' => 600,
            ])
            ->assertRedirect(route('admin.dns.index'));

        $record->refresh();

        $this->assertSame('203.0.113.99', $record->content);
        $this->assertSame(600, $record->ttl);
    }

    public function test_a_record_change_is_rolled_back_when_bind_refuses_it(): void
    {
        $zone = $this->zone();
        $record = $zone->records()->first();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->andThrow(new RuntimeException('BIND rejected the zone example.com.'));
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.dns.index'))
            ->put(route('admin.dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => '203.0.113.99',
                'ttl' => 600,
            ])
            ->assertSessionHas('error');

        $this->assertSame('203.0.113.10', $record->fresh()->content);
    }

    public function test_a_bad_value_is_refused_before_the_zone_is_written(): void
    {
        $zone = $this->zone();
        $record = $zone->records()->first();

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.dns.index'))
            ->put(route('admin.dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => 'not an address',
            ])
            ->assertSessionHasErrors('content');

        $this->assertSame('203.0.113.10', $record->fresh()->content);
    }

    public function test_a_record_of_another_zone_is_refused(): void
    {
        $zone = $this->zone();
        $other = DnsZone::create(['domain' => 'other.com', 'ip' => '203.0.113.20']);
        $record = $other->records()->create(['name' => 'www', 'type' => 'A', 'content' => '203.0.113.20', 'ttl' => 3600]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->put(route('admin.dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => '203.0.113.99',
            ])
            ->assertNotFound();
    }

    public function test_the_alert_says_when_apache_rejects_its_configuration(): void
    {
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('isEnabled')->andReturn(false);
        $sites->shouldReceive('checkConfig')->andThrow(new RuntimeException(
            "AH00526: Syntax error on line 3 of /etc/apache2/sites-enabled/bad.conf\nmore text",
        ));
        $this->app->instance(ApacheSites::class, $sites);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringContainsString(
            'Apache rejects its configuration: AH00526: Syntax error on line 3',
            $this->alertText(),
        );
    }

    public function test_the_alert_says_when_the_newest_backup_has_no_server_data(): void
    {
        Backup::create(['filename' => 'full-20261213-200000.tar.gz', 'kind' => 'full', 'size' => 10, 'has_system' => false]);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringContainsString('The newest full backup does not hold the mail', $this->alertText());
    }

    public function test_no_coverage_alert_when_the_backup_has_the_server_data(): void
    {
        Backup::create(['filename' => 'full-20261213-200000.tar.gz', 'kind' => 'full', 'size' => 10, 'has_system' => true]);

        $this->artisan('panel:alerts', ['--no-mail' => true])->assertSuccessful();

        $this->assertStringNotContainsString('The newest full backup does not hold the mail', $this->alertText());
    }

    private function alertText(): string
    {
        $cached = (array) cache('panel.alerts');

        return collect($cached['items'] ?? [])->pluck('text')->implode(' ');
    }
}
