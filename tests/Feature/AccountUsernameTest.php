<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\User;
use App\Services\AccountMail;
use App\Services\AccountManager;
use App\Services\ApacheSites;
use App\Services\DnsZones;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class AccountUsernameTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_hosting_account_can_log_in_with_its_username(): void
    {
        $user = User::factory()->create([
            'username' => 'alice',
            'role' => 'operator',
            'password' => 'secret-password',
        ]);

        $this->post('/login', [
            'email' => 'alice',
            'password' => 'secret-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_username_password_is_rejected(): void
    {
        User::factory()->create([
            'username' => 'alice',
            'role' => 'operator',
            'password' => 'secret-password',
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'alice',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_the_account_form_asks_for_a_username(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $package = HostingPackage::default();

        $this->actingAs($admin)
            ->from('/accounts')
            ->post('/accounts', [
                'domain' => 'example.com',
                'name' => 'Example',
                'email' => 'owner@example.com',
                'password' => 'secret-password1',
                'package_id' => $package->id,
            ])
            ->assertSessionHasErrors('username');

        $this->assertDatabaseMissing('users', ['email' => 'owner@example.com']);
    }

    public function test_the_account_manager_saves_the_username(): void
    {
        $package = HostingPackage::default();

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('create')->once();
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $dns = Mockery::mock(DnsZones::class);
        $dns->shouldReceive('createIfMissing')->once();
        $this->app->instance(DnsZones::class, $dns);

        $user = app(AccountManager::class)->create(
            $package,
            'example.com',
            'Example',
            'owner@example.com',
            'secret-password1',
            null,
            'Example_User',
        );

        $this->assertSame('example_user', $user->username);
        $this->assertSame('example_user', $user->loginName());
    }

    public function test_the_admin_can_reset_a_password_and_send_it_by_mail(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $account = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'username' => 'alice',
            'package_id' => HostingPackage::default()->id,
        ]);

        $mail = Mockery::mock(AccountMail::class);
        $mail->shouldReceive('sendPasswordReset')->once()->andReturn(true);
        $this->app->instance(AccountMail::class, $mail);

        $this->actingAs($admin)
            ->from('/accounts')
            ->post(route('accounts.password-email', $account))
            ->assertRedirect('/accounts')
            ->assertSessionHas('status');

        $this->assertTrue($account->fresh()->must_change_password);
        $this->assertFalse(Hash::check('password', $account->fresh()->password));
    }
}
