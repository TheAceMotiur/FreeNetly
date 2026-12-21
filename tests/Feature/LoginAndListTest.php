<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\HostingPackage;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\BackupService;
use App\Services\StorageUsage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

/**
 * Sign-in history, own details, mail password rule, backup choice and pages.
 */
class LoginAndListTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user, string $domain): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    private function account(string $domain = 'example.com'): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
        ]);
    }

    public function test_a_login_writes_the_last_sign_in(): void
    {
        $user = User::factory()->create(['password' => 'secret-password']);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ])->assertRedirect();

        $fresh = $user->fresh();

        $this->assertNotNull($fresh->last_login_at);
        $this->assertSame('127.0.0.1', $fresh->last_login_ip);
    }

    public function test_email_case_does_not_block_a_login(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'email' => 'owner@example.com',
            'password' => 'secret-password',
        ]);

        $this->post('/login', [
            'email' => ' Owner@Example.COM ',
            'password' => 'secret-password',
        ])->assertRedirect();

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_panel_user_email_is_saved_in_lower_case(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->post(route('users.store'), [
                'name' => 'New User',
                'email' => 'Mixed@Example.COM',
                'password' => 'NewSecret12345',
                'role' => 'operator',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('users', ['email' => 'mixed@example.com']);

        $this->actingAs($admin)
            ->from(route('users.index'))
            ->post(route('users.store'), [
                'name' => 'Copy User',
                'email' => 'MIXED@example.com',
                'password' => 'NewSecret12345',
                'role' => 'operator',
            ])
            ->assertSessionHasErrors('email');

        $this->assertDatabaseCount('users', 2);
    }

    public function test_a_user_changes_the_own_details(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'Secret12345abc',
            'name' => 'Old Name',
        ]);

        $this->actingAs($user)
            ->post(route('account.update'), [
                'name' => 'New Name',
                'email' => 'new@example.com',
                'current_password' => 'Secret12345abc',
            ])
            ->assertSessionHas('status');

        $fresh = $user->fresh();

        $this->assertSame('New Name', $fresh->name);
        $this->assertSame('new@example.com', $fresh->email);
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.update']);
    }

    public function test_a_wrong_current_password_keeps_the_details(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'Secret12345abc',
            'name' => 'Old Name',
        ]);

        $this->actingAs($user)
            ->from(route('account.show'))
            ->post(route('account.update'), [
                'name' => 'New Name',
                'email' => 'new@example.com',
                'current_password' => 'wrong-password',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertSame('Old Name', $user->fresh()->name);
    }

    public function test_the_account_page_shows_the_details_form(): void
    {
        $user = $this->account();

        $this->actingAs($user)
            ->get(route('account.show'))
            ->assertOk()
            ->assertSee('Your details')
            ->assertSee('Last sign-in');
    }

    public function test_a_short_mailbox_password_is_refused(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.store'), [
                'website_id' => $site->id,
                'local' => 'info',
                'password' => 'Short-pass1',
                'quota_mb' => 256,
            ])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseCount('mailboxes', 0);
    }

    public function test_the_backup_page_offers_every_site_of_the_account(): void
    {
        $user = $this->account();
        $this->site($user, 'one.example.com');
        $this->site($user, 'two.example.com');

        $this->actingAs($user)
            ->get(route('backups.index'))
            ->assertOk()
            ->assertSee('one.example.com')
            ->assertSee('two.example.com');
    }

    public function test_a_user_backs_up_the_chosen_site(): void
    {
        $user = $this->account();
        $this->site($user, 'one.example.com');
        $second = $this->site($user, 'two.example.com');

        $service = Mockery::mock(BackupService::class);
        $service->shouldReceive('accountLimitError')->once()->andReturnNull();
        $service->shouldReceive('createSite')->once()
            ->withArgs(fn ($row) => $row->id === $second->id)
            ->andReturn(Backup::create([
                'filename' => 'site-two.example.com-20261225-030000.tar.gz',
                'kind' => 'site',
                'website_id' => $second->id,
                'size' => 1,
            ]));
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($user)
            ->post(route('backups.store'), ['website_id' => $second->id])
            ->assertSessionHas('status');
    }

    public function test_a_user_cannot_back_up_the_site_of_another_account(): void
    {
        $user = $this->account();
        $this->site($user, 'one.example.com');

        $other = $this->account('other.com');
        $stranger = $this->site($other, 'other.com');

        $service = Mockery::mock(BackupService::class);
        $service->shouldNotReceive('createSite');
        $this->app->instance(BackupService::class, $service);

        $this->actingAs($user)
            ->from(route('backups.index'))
            ->post(route('backups.store'), ['website_id' => $stranger->id])
            ->assertSessionHas('error');
    }

    public function test_the_users_page_shows_two_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        User::factory()->count(51)->create(['role' => 'operator']);

        $this->actingAs($admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee('Page 1 of 2');
    }

    public function test_the_mail_page_shows_two_pages(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');

        for ($i = 1; $i <= 51; $i++) {
            Mailbox::create([
                'website_id' => $site->id,
                'user_id' => $user->id,
                'email' => 'box'.$i.'@example.com',
                'password' => 'x',
                'quota_mb' => 256,
            ]);
        }

        $usage = Mockery::mock(StorageUsage::class);
        $usage->shouldReceive('mailboxBytes')->andReturn(0);
        $this->app->instance(StorageUsage::class, $usage);

        $this->actingAs($user)
            ->get(route('mail.index'))
            ->assertOk()
            ->assertSee('Page 1 of 2');
    }
}
