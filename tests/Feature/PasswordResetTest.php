<?php

namespace Tests\Feature;

use App\Models\FtpAccount;
use App\Models\Mailbox;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Models\Website;
use App\Services\FtpAccounts;
use App\Services\MailAccounts;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user): Website
    {
        $website = Website::create([
            'domain' => 'example.com',
            'document_root' => '/var/www/example.com/public_html',
            'user_id' => $user->id,
        ]);

        $website->setRelation('user', $user);

        return $website;
    }

    public function test_a_mailbox_password_can_be_changed(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $oldHash = $mailbox->password;

        $this->actingAs($user)
            ->post(route('mail.password', $mailbox), ['password' => 'NewPassword2'])
            ->assertSessionHas('status');

        $newHash = $mailbox->fresh()->password;

        $this->assertNotSame($oldHash, $newHash);
        $this->assertTrue(hash_equals($newHash, crypt('NewPassword2', $newHash)));
        $this->assertFalse(hash_equals($newHash, crypt('OldPassword1', $newHash)));
    }

    public function test_a_short_mailbox_password_is_refused(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $before = $mailbox->password;

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.password', $mailbox), ['password' => 'short'])
            ->assertSessionHasErrors('password');

        $this->assertSame($before, $mailbox->fresh()->password);
    }

    public function test_another_user_cannot_change_a_mailbox_password(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $website = $this->site($owner);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $owner->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $this->actingAs($other)
            ->post(route('mail.password', $mailbox), ['password' => 'NewPassword2'])
            ->assertForbidden();
    }

    public function test_the_mail_service_keeps_the_mail_when_it_changes_the_password(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'x',
            'quota_mb' => 1024,
            'active' => true,
        ]);

        // The helper must not be called: no folder is touched.
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        app(MailAccounts::class)->changePassword($mailbox, 'NewPassword2');

        $this->assertSame($mailbox->id, Mailbox::where('email', 'info@example.com')->value('id'));
        $this->assertTrue(hash_equals($mailbox->fresh()->password, crypt('NewPassword2', $mailbox->fresh()->password)));
    }

    public function test_an_ftp_password_can_be_reset(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $account = FtpAccount::create([
            'user_id' => $user->id,
            'website_id' => $website->id,
            'username' => 'ftp_files_ab12',
            'home' => '/var/www/example.com',
        ]);

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldReceive('resetPassword')->once()->andReturn('Abcd1234Efgh5678');
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->post(route('ftp.password', $account))
            ->assertSessionHas('ftp_login')
            ->assertSessionHas('status');

        $this->assertSame('Abcd1234Efgh5678', session('ftp_login')['password']);
    }

    public function test_a_mailbox_quota_can_be_changed(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        // No helper call: only the value in the table changes.
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('run');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('mail.quota', $mailbox), ['quota_mb' => 2048])
            ->assertSessionHas('status');

        $this->assertSame(2048, $mailbox->fresh()->quota_mb);
    }

    public function test_a_quota_below_the_minimum_is_refused(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $website = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.quota', $mailbox), ['quota_mb' => 10])
            ->assertSessionHasErrors('quota_mb');

        $this->assertSame(1024, $mailbox->fresh()->quota_mb);
    }

    public function test_another_user_cannot_change_a_mailbox_quota(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $website = $this->site($owner);
        $mailbox = Mailbox::create([
            'website_id' => $website->id,
            'user_id' => $owner->id,
            'email' => 'info@example.com',
            'password' => crypt('OldPassword1', '$6$abc'),
            'quota_mb' => 1024,
            'active' => true,
        ]);

        $this->actingAs($other)
            ->post(route('mail.quota', $mailbox), ['quota_mb' => 2048])
            ->assertForbidden();

        $this->assertSame(1024, $mailbox->fresh()->quota_mb);
    }

    public function test_a_database_password_can_be_reset(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('resetPassword')->once()->with('shop')->andReturn('Abcd1234Efgh5678Ijkl9012');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($user)
            ->post(route('databases.password', $database))
            ->assertRedirect(route('databases.index'))
            ->assertSessionHas('status')
            ->assertSessionHas('credentials');

        $this->assertSame('Abcd1234Efgh5678Ijkl9012', session('credentials')['password']);
        $this->assertSame('shop_u', session('credentials')['username']);
    }

    public function test_another_user_cannot_reset_a_database_password(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $owner->id]);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldNotReceive('resetPassword');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($other)
            ->post(route('databases.password', $database))
            ->assertForbidden();
    }

    public function test_another_user_cannot_reset_an_ftp_password(): void
    {
        $owner = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);
        $website = $this->site($owner);
        $account = FtpAccount::create([
            'user_id' => $owner->id,
            'website_id' => $website->id,
            'username' => 'ftp_files_ab12',
            'home' => '/var/www/example.com',
        ]);

        $this->actingAs($other)
            ->post(route('ftp.password', $account))
            ->assertForbidden();
    }
}
