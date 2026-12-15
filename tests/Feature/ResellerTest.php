<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\HostingPackage;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Services\ApacheSites;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ResellerTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_makes_an_account_a_reseller(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = $this->account('reseller.com');

        $this->actingAs($admin)
            ->post('/admin/resellers', [
                'account_id' => $account->id,
                'max_accounts' => 5,
                'disk_mb' => 10240,
                'bandwidth_mb' => 102400,
            ])
            ->assertRedirect('/admin/resellers');

        $account->refresh();

        $this->assertTrue($account->is_reseller);
        $this->assertSame(5, $account->reseller_max_accounts);
        $this->assertSame(10240, $account->reseller_disk_mb);
        $this->assertSame(102400, $account->reseller_bandwidth_mb);

        $this->actingAs($admin)
            ->get('/admin/resellers')
            ->assertOk()
            ->assertSee('reseller.com')
            ->assertSee('Make an account a reseller');
    }

    public function test_an_operator_cannot_open_the_resellers_page(): void
    {
        $this->actingAs($this->account('mine.com'))
            ->get('/admin/resellers')
            ->assertForbidden();
    }

    public function test_a_reseller_makes_an_account_within_the_limits(): void
    {
        $reseller = $this->reseller();
        $package = HostingPackage::default();

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->once()->with('sub.example.com')->andReturnFalse();
        $sites->shouldReceive('create')->once();
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/sub.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $this->actingAs($reseller)
            ->get('/reseller')
            ->assertOk()
            ->assertSee('Create an account')
            ->assertSee('Your reseller features and limits')
            ->assertSee('Packages open to you');

        $this->actingAs($reseller)
            ->post('/reseller/accounts', [
                'domain' => 'sub.example.com',
                'name' => 'Sub Owner',
                'email' => 'sub@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
            ])
            ->assertRedirect('/reseller')
            ->assertSessionHas('account_login');

        $sub = User::where('email', 'sub@example.com')->firstOrFail();

        $this->assertSame($reseller->id, $sub->reseller_id);
        $this->assertSame('operator', $sub->role);
        $this->assertSame('sub.example.com', $sub->domain);
        $this->assertDatabaseHas('websites', [
            'domain' => 'sub.example.com',
            'user_id' => $sub->id,
        ]);
    }

    public function test_the_reseller_account_limit_is_enforced(): void
    {
        $reseller = $this->reseller(['reseller_max_accounts' => 1]);
        $package = HostingPackage::default();

        User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'first.com',
            'reseller_id' => $reseller->id,
        ]);

        $this->actingAs($reseller)
            ->from('/reseller')
            ->post('/reseller/accounts', [
                'domain' => 'second.com',
                'name' => 'Second',
                'email' => 'second@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
            ])
            ->assertRedirect('/reseller')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_the_reseller_disk_budget_is_enforced(): void
    {
        $reseller = $this->reseller(['reseller_disk_mb' => 1024]);
        $package = HostingPackage::default();

        User::factory()->create([
            'role' => 'operator',
            'package_id' => $package->id,
            'domain' => 'first.com',
            'reseller_id' => $reseller->id,
        ]);

        $this->actingAs($reseller)
            ->from('/reseller')
            ->post('/reseller/accounts', [
                'domain' => 'second.com',
                'name' => 'Second',
                'email' => 'second@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
            ])
            ->assertRedirect('/reseller')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_an_operator_cannot_open_the_reseller_page(): void
    {
        $this->actingAs($this->account('mine.com'))
            ->get('/reseller')
            ->assertForbidden();
    }

    public function test_reseller_rights_stay_while_accounts_exist(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reseller = $this->reseller();

        User::factory()->create([
            'role' => 'operator',
            'package_id' => HostingPackage::default()->id,
            'domain' => 'sub.com',
            'reseller_id' => $reseller->id,
        ]);

        $this->actingAs($admin)
            ->from('/admin/resellers')
            ->post('/admin/resellers/'.$reseller->id.'/revoke')
            ->assertRedirect('/admin/resellers')
            ->assertSessionHas('error');

        $this->assertTrue($reseller->refresh()->is_reseller);
    }

    public function test_the_reseller_bandwidth_budget_is_enforced(): void
    {
        $reseller = $this->reseller(['reseller_bandwidth_mb' => 51200]);
        $this->subAccount($reseller, 'first.com');

        $this->actingAs($reseller)
            ->from('/reseller')
            ->post('/reseller/accounts', [
                'domain' => 'second.com',
                'name' => 'Second',
                'email' => 'second@example.com',
                'password' => 'secret-password1',
                'package_id' => HostingPackage::default()->id,
            ])
            ->assertRedirect('/reseller')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'second@example.com']);
    }

    public function test_a_limit_below_what_the_reseller_uses_is_refused(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reseller = $this->reseller(['reseller_max_accounts' => 3]);
        $this->subAccount($reseller, 'a.com');
        $this->subAccount($reseller, 'b.com');

        $this->actingAs($admin)
            ->from('/admin/resellers')
            ->post('/admin/resellers/'.$reseller->id.'/limits', [
                'max_accounts' => 1,
                'disk_mb' => 10240,
                'bandwidth_mb' => 102400,
            ])
            ->assertRedirect('/admin/resellers')
            ->assertSessionHas('error');

        $this->assertSame(3, $reseller->refresh()->reseller_max_accounts);
    }

    public function test_a_package_that_is_not_open_to_resellers_is_refused(): void
    {
        $reseller = $this->reseller();

        $closed = HostingPackage::create([
            'name' => 'Closed',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 1,
            'mysql_databases' => 1,
            'addon_domains' => 1,
            'parked_domains' => 1,
            'reseller_allowed' => false,
        ]);

        $this->actingAs($reseller)
            ->from('/reseller')
            ->post('/reseller/accounts', [
                'domain' => 'blocked.com',
                'name' => 'Blocked',
                'email' => 'blocked@example.com',
                'password' => 'secret-password1',
                'package_id' => $closed->id,
            ])
            ->assertRedirect('/reseller')
            ->assertSessionHas('error');

        $this->assertDatabaseMissing('users', ['email' => 'blocked@example.com']);
    }

    public function test_a_reseller_manages_its_own_account(): void
    {
        $reseller = $this->reseller();
        $sub = $this->subAccount($reseller, 'sub.demo.test');

        $this->actingAs($reseller)
            ->post('/reseller/accounts/'.$sub->id.'/suspend')
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertNotNull($sub->refresh()->suspended_at);

        $this->actingAs($reseller)
            ->post('/reseller/accounts/'.$sub->id.'/resume')
            ->assertRedirect();
        $this->assertNull($sub->refresh()->suspended_at);

        $this->actingAs($reseller)
            ->post('/reseller/accounts/'.$sub->id.'/password', ['password' => 'new-password11'])
            ->assertRedirect()
            ->assertSessionHas('status');
        $this->assertTrue($sub->refresh()->must_change_password);
    }

    public function test_a_reseller_cannot_manage_the_account_of_another_reseller(): void
    {
        $one = $this->reseller();
        $two = $this->reseller(['domain' => 'other.test']);
        $sub = $this->subAccount($two, 'sub.other.test');

        $this->actingAs($one)
            ->post('/reseller/accounts/'.$sub->id.'/suspend')
            ->assertNotFound();

        $this->assertNull($sub->refresh()->suspended_at);
    }

    public function test_a_reseller_removes_its_own_account(): void
    {
        $reseller = $this->reseller();
        $sub = $this->subAccount($reseller, 'gone.test');

        $this->actingAs($reseller)
            ->delete('/reseller/accounts/'.$sub->id)
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseMissing('users', ['id' => $sub->id]);
    }

    public function test_the_admin_cannot_remove_a_reseller_with_accounts_by_accident(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reseller = $this->reseller();
        $sub = $this->subAccount($reseller, 'sub.demo.test');

        $this->actingAs($admin)
            ->from('/accounts')
            ->post('/accounts/'.$reseller->id.'/terminate')
            ->assertRedirect('/accounts')
            ->assertSessionHas('error');

        $this->assertDatabaseHas('users', ['id' => $reseller->id]);
        $this->assertDatabaseHas('users', ['id' => $sub->id]);

        $this->actingAs($admin)
            ->post('/accounts/'.$reseller->id.'/terminate', ['with_accounts' => 1])
            ->assertRedirect('/accounts');

        $this->assertDatabaseMissing('users', ['id' => $reseller->id]);
        $this->assertDatabaseMissing('users', ['id' => $sub->id]);
    }

    public function test_suspending_a_reseller_suspends_its_accounts(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reseller = $this->reseller();
        $sub = $this->subAccount($reseller, 'sub.demo.test');

        $this->actingAs($admin)->post('/accounts/'.$reseller->id.'/suspend');
        $this->assertNotNull($sub->refresh()->suspended_at);

        $this->actingAs($admin)->post('/accounts/'.$reseller->id.'/resume');
        $this->assertNull($sub->refresh()->suspended_at);
    }

    public function test_the_activity_log_filters_by_reseller(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $reseller = $this->reseller();

        ActivityLog::create([
            'user_id' => $admin->id,
            'reseller_id' => $reseller->id,
            'action' => 'reseller.account.suspend',
            'description' => 'Work done for the reseller',
        ]);
        ActivityLog::create([
            'user_id' => $admin->id,
            'action' => 'account.create',
            'description' => 'Direct work of the admin',
        ]);

        $this->actingAs($admin)
            ->get('/activity?reseller='.$reseller->id)
            ->assertOk()
            ->assertSee('Work done for the reseller')
            ->assertDontSee('Direct work of the admin');
    }

    public function test_a_reseller_cannot_move_an_account_to_a_package_that_is_too_small(): void
    {
        $reseller = $this->reseller();
        $sub = $this->subAccount($reseller, 'sub.demo.test');

        for ($i = 1; $i <= 3; $i++) {
            ManagedDatabase::create([
                'name' => 'app_'.$i,
                'username' => 'app_'.$i.'_u',
                'user_id' => $sub->id,
            ]);
        }

        $small = HostingPackage::create([
            'name' => 'Tiny',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 1,
            'mysql_databases' => 1,
            'addon_domains' => 1,
            'parked_domains' => 1,
            'reseller_allowed' => true,
        ]);

        $this->actingAs($reseller)
            ->from('/reseller')
            ->post('/reseller/accounts/'.$sub->id.'/package', ['package_id' => $small->id])
            ->assertRedirect('/reseller')
            ->assertSessionHas('error');

        $this->assertSame(HostingPackage::default()->id, $sub->fresh()->package_id);
    }

    private function subAccount(User $reseller, string $domain): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'package_id' => HostingPackage::default()->id,
            'domain' => $domain,
            'reseller_id' => $reseller->id,
        ]);
    }

    private function account(string $domain): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'package_id' => HostingPackage::default()->id,
            'domain' => $domain,
        ]);
    }

    private function reseller(array $overrides = []): User
    {
        return User::factory()->create(array_merge([
            'role' => 'operator',
            'package_id' => HostingPackage::default()->id,
            'domain' => 'reseller.com',
            'is_reseller' => true,
            'reseller_max_accounts' => 2,
            'reseller_disk_mb' => 3072,
            'reseller_bandwidth_mb' => 153600,
        ], $overrides));
    }
}
