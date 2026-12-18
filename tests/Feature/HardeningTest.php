<?php

namespace Tests\Feature;

use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\ManagedDatabase;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\ParkedDomains;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Guards that keep one bad change away from live sites.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase;

    private function package(string $name, array $limits = []): HostingPackage
    {
        return HostingPackage::create($limits + [
            'name' => $name,
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 5,
            'mysql_databases' => 5,
            'addon_domains' => 5,
            'parked_domains' => 5,
        ]);
    }

    private function site(User $user, string $domain): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    private function mockSites(): void
    {
        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $sites->shouldNotReceive('create');
        $this->app->instance(ApacheSites::class, $sites);
    }

    public function test_an_account_cannot_take_a_parked_domain(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['role' => 'operator', 'domain' => 'owner.com']);
        $parked = ParkedDomain::create([
            'user_id' => $owner->id,
            'website_id' => $this->site($owner, 'owner.com')->id,
            'domain' => 'parked.com',
        ]);

        $this->mockSites();

        $this->actingAs($admin)
            ->from('/accounts')
            ->post('/accounts', [
                'domain' => 'parked.com',
                'username' => 'parked_user',
                'name' => 'Parked',
                'email' => 'new@example.com',
                'password' => 'secret-password1',
                'package_id' => HostingPackage::default()->id,
            ])
            ->assertRedirect('/accounts')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'new@example.com']);
        $this->assertNotNull($parked->fresh());
    }

    public function test_a_website_cannot_take_the_domain_of_another_account(): void
    {
        $owner = User::factory()->create(['role' => 'operator', 'domain' => 'taken.com']);
        $this->site($owner, 'taken.com');

        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'mine.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $this->site($user, 'mine.com');

        $this->mockSites();

        $this->actingAs($user)
            ->from('/websites')
            ->post('/websites', ['domain' => 'taken.com', 'php_version' => '8.3'])
            ->assertRedirect('/websites')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('websites', [
            'domain' => 'taken.com',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_staging_copy_cannot_take_a_parked_domain(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'mine.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = $this->site($user, 'mine.com');

        ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'domain' => 'parked.com',
        ]);

        $this->mockSites();

        $this->actingAs($user)
            ->from('/websites')
            ->post(route('websites.staging', $site), ['domain' => 'parked.com'])
            ->assertRedirect('/websites')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('websites', ['domain' => 'parked.com']);
    }

    public function test_a_staging_copy_refuses_the_database_of_another_account(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'mine.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = $this->site($user, 'mine.com');

        $other = User::factory()->create(['role' => 'operator', 'domain' => 'other.com']);
        $foreign = ManagedDatabase::create([
            'name' => 'foreign_db',
            'username' => 'foreign_user',
            'user_id' => $other->id,
        ]);

        $this->mockSites();

        $this->actingAs($user)
            ->from(route('websites.index'))
            ->post(route('websites.staging', $site), [
                'domain' => 'staging.mine.com',
                'database_id' => $foreign->id,
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('websites', ['domain' => 'staging.mine.com']);
        $this->assertDatabaseCount('managed_databases', 1);
    }

    public function test_a_package_that_is_too_small_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        for ($i = 1; $i <= 3; $i++) {
            ManagedDatabase::create([
                'name' => 'app_'.$i,
                'username' => 'app_'.$i.'_u',
                'user_id' => $account->id,
            ]);
        }

        $small = $this->package('Small', ['mysql_databases' => 1]);

        $this->actingAs($admin)
            ->from('/accounts')
            ->post(route('accounts.package', $account), ['package_id' => $small->id])
            ->assertRedirect('/accounts')
            ->assertSessionHas('error');

        $this->assertSame(HostingPackage::default()->id, $account->fresh()->package_id);
    }

    public function test_a_package_change_is_written_to_the_activity_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $this->site($account, 'example.com');
        $other = $this->package('Other');

        $this->actingAs($admin)
            ->from('/accounts')
            ->post(route('accounts.package', $account), ['package_id' => $other->id])
            ->assertSessionHas('status');

        $this->assertSame($other->id, $account->fresh()->package_id);
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.package']);
    }

    public function test_an_admin_can_move_an_account_to_a_closed_reseller_package(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $this->site($account, 'example.com');
        $closed = $this->package('Closed');
        $closed->update(['reseller_allowed' => false]);

        $this->actingAs($admin)
            ->from('/accounts')
            ->post(route('accounts.package', $account), ['package_id' => $closed->id])
            ->assertSessionHas('status');

        $this->assertSame($closed->id, $account->fresh()->package_id);
    }

    public function test_a_password_change_is_written_to_the_activity_log(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        $this->actingAs($admin)
            ->from('/accounts')
            ->post(route('accounts.password', $account), [
                'password' => 'NewSecret12345',
                'password_confirmation' => 'NewSecret12345',
            ])
            ->assertSessionHas('status');

        $this->assertTrue($account->fresh()->must_change_password);
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.password']);
    }

    public function test_five_wrong_two_factor_codes_end_the_login(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'secret-password',
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ])->assertRedirect(route('two-factor.show'));

        for ($i = 1; $i <= 4; $i++) {
            $this->post('/two-factor', ['code' => '000000'])
                ->assertSessionHasErrors('code');
        }

        $this->post('/two-factor', ['code' => '000000'])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertNull(session('two_factor_id'));
    }

    public function test_a_dns_zone_of_a_live_website_is_not_removed(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create(['role' => 'operator', 'domain' => 'example.com']);
        $this->site($account, 'example.com');

        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '203.0.113.10']);

        $this->actingAs($admin)
            ->from(route('admin.dns.index'))
            ->delete(route('admin.dns.destroy', $zone))
            ->assertRedirect(route('admin.dns.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
    }

    public function test_a_parked_domain_cannot_take_another_website(): void
    {
        $owner = User::factory()->create([
            'role' => 'operator',
            'domain' => 'owner.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $this->site($owner, 'taken.com');

        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'mine.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $mine = $this->site($user, 'mine.com');

        $parked = Mockery::mock(ParkedDomains::class);
        $parked->shouldNotReceive('park');
        $this->app->instance(ParkedDomains::class, $parked);

        $this->actingAs($user)
            ->from(route('parked.index'))
            ->post(route('parked.store'), [
                'website_id' => $mine->id,
                'domain' => 'taken.com',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('parked_domains', 0);
    }

    public function test_a_mail_alias_cannot_point_to_itself(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);
        $site = $this->site($user, 'example.com');

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.aliases.store'), [
                'website_id' => $site->id,
                'local' => 'info',
                'destination' => 'info@example.com',
            ])
            ->assertRedirect(route('mail.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('mail_aliases', 0);
    }
}
