<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

/**
 * Account features: DNS records for own domains, own activity and API tokens.
 */
class UserFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $domain = 'example.com'): User
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
        ]);

        Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);

        return $user;
    }

    private function zone(string $domain = 'example.com', array $withRecords = []): DnsZone
    {
        $zone = DnsZone::create(['domain' => $domain, 'ip' => '203.0.113.10']);

        foreach ($withRecords as $record) {
            $zone->records()->create($record + ['ttl' => 3600]);
        }

        return $zone;
    }

    public function test_an_account_sees_only_its_own_dns_zones(): void
    {
        $mine = $this->account('mine.test');
        $other = $this->account('other.test');

        $this->zone('mine.test', [
            ['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10'],
        ]);
        $this->zone('other.test', [
            ['name' => 'www', 'type' => 'A', 'content' => '198.51.100.22'],
        ]);

        $this->actingAs($mine)
            ->get('/dns')
            ->assertOk()
            ->assertSee('mine.test')
            ->assertSee('203.0.113.10')
            ->assertDontSee('other.test')
            ->assertDontSee('198.51.100.22');

        $this->assertNotNull($other);
    }

    public function test_an_account_can_add_edit_and_remove_a_record_in_the_own_zone(): void
    {
        $user = $this->account();
        $zone = $this->zone();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->times(3)->andReturn('The zone is saved.');
        });

        $this->actingAs($user)
            ->post(route('dns.records.store', $zone), [
                'name' => 'shop',
                'type' => 'CNAME',
                'content' => 'shops.example.net',
                'ttl' => 600,
            ])
            ->assertRedirect(route('dns.index'))
            ->assertSessionHas('status');

        $record = $zone->records()->where('name', 'shop')->firstOrFail();

        $this->assertSame('shops.example.net', $record->content);
        $this->assertDatabaseHas('activity_logs', ['action' => 'dns.record.create']);

        $this->actingAs($user)
            ->put(route('dns.records.update', [$zone, $record]), [
                'name' => 'shop',
                'type' => 'CNAME',
                'content' => 'store.example.net',
                'ttl' => 600,
            ])
            ->assertRedirect(route('dns.index'))
            ->assertSessionHas('status');

        $this->assertSame('store.example.net', $record->fresh()->content);
        $this->assertDatabaseHas('activity_logs', ['action' => 'dns.record.update']);

        $this->actingAs($user)
            ->delete(route('dns.records.destroy', [$zone, $record]))
            ->assertRedirect(route('dns.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('dns_records', ['id' => $record->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'dns.record.delete']);
    }

    public function test_a_record_change_is_rolled_back_when_bind_refuses_it(): void
    {
        $user = $this->account();
        $zone = $this->zone('example.com', [
            ['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10'],
        ]);
        $record = $zone->records()->firstOrFail();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->andThrow(new RuntimeException('BIND rejected the zone example.com.'));
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->put(route('dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => '203.0.113.99',
            ])
            ->assertSessionHas('error');

        $this->assertSame('203.0.113.10', $record->fresh()->content);
    }

    public function test_an_account_cannot_change_another_accounts_zone_or_record(): void
    {
        $intruder = $this->account('intruder.test');
        $this->account('victim.test');
        $zone = $this->zone('victim.test', [
            ['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10'],
        ]);
        $record = $zone->records()->firstOrFail();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($intruder)
            ->post(route('dns.records.store', $zone), [
                'name' => 'evil',
                'type' => 'A',
                'content' => '198.51.100.99',
            ])
            ->assertNotFound();

        $this->actingAs($intruder)
            ->put(route('dns.records.update', [$zone, $record]), [
                'name' => 'www',
                'type' => 'A',
                'content' => '198.51.100.99',
            ])
            ->assertNotFound();

        $this->actingAs($intruder)
            ->delete(route('dns.records.destroy', [$zone, $record]))
            ->assertNotFound();

        $this->actingAs($intruder)
            ->post(route('dns.store'), ['domain' => 'victim.test'])
            ->assertNotFound();

        $this->assertDatabaseHas('dns_records', [
            'id' => $record->id,
            'content' => '203.0.113.10',
        ]);
    }

    public function test_an_account_cannot_add_a_nameserver_record(): void
    {
        $user = $this->account();
        $zone = $this->zone();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->post(route('dns.records.store', $zone), [
                'name' => '@',
                'type' => 'NS',
                'content' => 'ns1.other.example',
            ])
            ->assertSessionHasErrors('type');

        $this->assertDatabaseCount('dns_records', 0);
    }

    public function test_an_account_can_create_a_zone_for_its_parked_domain(): void
    {
        $user = $this->account();
        $site = Website::where('user_id', $user->id)->firstOrFail();

        ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'domain' => 'parked.test',
        ]);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn('The zone is saved.');
        });

        $this->actingAs($user)
            ->get('/dns')
            ->assertOk()
            ->assertSee('parked.test');

        $this->actingAs($user)
            ->post(route('dns.store'), ['domain' => 'parked.test'])
            ->assertRedirect(route('dns.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dns_zones', ['domain' => 'parked.test']);
    }

    public function test_an_account_cannot_change_the_nameserver_glue_records(): void
    {
        $user = $this->account();
        $zone = $this->zone('example.com', [
            ['name' => 'ns1', 'type' => 'A', 'content' => '203.0.113.10'],
        ]);
        $record = $zone->records()->firstOrFail();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->put(route('dns.records.update', [$zone, $record]), [
                'name' => 'ns1',
                'type' => 'A',
                'content' => '198.51.100.99',
            ])
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->delete(route('dns.records.destroy', [$zone, $record]))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_records', [
            'id' => $record->id,
            'content' => '203.0.113.10',
        ]);
    }

    public function test_an_account_can_create_a_missing_zone_for_its_own_site(): void
    {
        $user = $this->account();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->andReturn('The zone is saved.');
        });

        $this->actingAs($user)
            ->post(route('dns.store'), ['domain' => 'example.com'])
            ->assertRedirect(route('dns.index'))
            ->assertSessionHas('status');

        $zone = DnsZone::where('domain', 'example.com')->firstOrFail();

        $this->assertSame(4, $zone->records()->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'dns.zone.create']);
    }

    public function test_the_activity_page_shows_only_the_own_actions(): void
    {
        $mine = $this->account('mine.test');
        $other = $this->account('other.test');

        ActivityLog::create([
            'user_id' => $mine->id,
            'action' => 'site.create',
            'description' => 'Created website mine.test',
            'ip' => '203.0.113.5',
        ]);
        ActivityLog::create([
            'user_id' => $other->id,
            'action' => 'site.create',
            'description' => 'Created website other.test',
            'ip' => '203.0.113.6',
        ]);

        $this->actingAs($mine)
            ->get(route('account.activity'))
            ->assertOk()
            ->assertSee('Created website mine.test')
            ->assertSee('203.0.113.5')
            ->assertDontSee('Created website other.test')
            ->assertDontSee('203.0.113.6');
    }

    public function test_an_account_can_create_and_remove_an_api_token(): void
    {
        $user = $this->account();

        $this->actingAs($user)
            ->get(route('api-tokens.index'))
            ->assertOk()
            ->assertSee('Create a token');

        $this->actingAs($user)
            ->post(route('api-tokens.store'), ['name' => ' backup script '])
            ->assertRedirect(route('api-tokens.index'))
            ->assertSessionHas('plain_token');

        $plain = (string) session('plain_token');
        $token = ApiToken::where('user_id', $user->id)->firstOrFail();

        $this->assertStringStartsWith('fn_', $plain);
        $this->assertSame('backup script', $token->name);
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertDatabaseHas('activity_logs', ['action' => 'api.token.create']);

        $this->actingAs($user)
            ->delete(route('api-tokens.destroy', $token))
            ->assertRedirect(route('api-tokens.index'))
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('api_tokens', ['id' => $token->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'api.token.delete']);
    }

    public function test_an_account_cannot_remove_another_accounts_api_token(): void
    {
        $mine = $this->account('mine.test');
        $other = $this->account('other.test');
        [$token] = ApiToken::issue($other, 'other script');

        $this->actingAs($mine)
            ->delete(route('api-tokens.destroy', $token))
            ->assertNotFound();

        $this->assertDatabaseHas('api_tokens', ['id' => $token->id]);
    }

    public function test_a_token_name_must_not_be_empty(): void
    {
        $user = $this->account();

        $this->actingAs($user)
            ->from(route('api-tokens.index'))
            ->post(route('api-tokens.store'), ['name' => '   '])
            ->assertSessionHasErrors('name');

        $this->assertDatabaseCount('api_tokens', 0);
    }

    public function test_an_account_cannot_add_a_nameserver_address(): void
    {
        $user = $this->account();
        $zone = $this->zone();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->post(route('dns.records.store', $zone), [
                'name' => 'ns1',
                'type' => 'A',
                'content' => '198.51.100.99',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('dns_records', 0);
    }

    public function test_an_account_cannot_rename_a_record_to_a_nameserver_name(): void
    {
        $user = $this->account();
        $zone = $this->zone('example.com', [
            ['name' => 'www', 'type' => 'A', 'content' => '203.0.113.10'],
        ]);
        $record = $zone->records()->firstOrFail();

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldNotReceive('runInput');
        });

        $this->actingAs($user)
            ->from(route('dns.index'))
            ->put(route('dns.records.update', [$zone, $record]), [
                'name' => 'ns2',
                'type' => 'A',
                'content' => '198.51.100.99',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_records', [
            'id' => $record->id,
            'name' => 'www',
        ]);
    }
}
