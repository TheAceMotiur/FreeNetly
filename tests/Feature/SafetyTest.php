<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\BackupService;
use App\Services\DiskQuota;
use App\Services\PanelCertificate;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Mockery;
use Tests\TestCase;

class SafetyTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_failed_login_is_written_for_fail2ban(): void
    {
        $file = sys_get_temp_dir().'/freenetly-auth-test.log';
        @unlink($file);
        config(['panel.auth_log' => $file]);

        User::factory()->create(['email' => 'owner@example.com', 'password' => 'secret-password']);

        $this->post(route('login.store'), [
            'email' => 'owner@example.com',
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertStringContainsString('Failed panel login from 127.0.0.1', (string) @file_get_contents($file));

        @unlink($file);
    }

    public function test_a_new_account_must_change_the_password_first(): void
    {
        $user = User::factory()->create(['role' => 'operator', 'must_change_password' => true]);

        $this->actingAs($user)
            ->get('/')
            ->assertRedirect(route('password.change'));
    }

    public function test_a_user_can_change_the_password_and_the_flag_goes_away(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'OldSecret12345',
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertOk();

        $this->actingAs($user)
            ->post(route('password.change.store'), [
                'current_password' => 'OldSecret12345',
                'password' => 'NewSecret12345',
                'password_confirmation' => 'NewSecret12345',
            ])
            ->assertRedirect(route('dashboard'));

        $fresh = $user->fresh();
        $this->assertFalse($fresh->must_change_password);
        $this->assertTrue(Hash::check('NewSecret12345', $fresh->password));
        $this->assertNotNull($fresh->password_changed_at);
    }

    public function test_a_wrong_current_password_keeps_the_flag(): void
    {
        $user = User::factory()->create([
            'role' => 'operator',
            'password' => 'OldSecret12345',
            'must_change_password' => true,
        ]);

        $this->actingAs($user)
            ->from(route('password.change'))
            ->post(route('password.change.store'), [
                'current_password' => 'WrongSecret12345',
                'password' => 'NewSecret12345',
                'password_confirmation' => 'NewSecret12345',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue($user->fresh()->must_change_password);
    }

    public function test_an_idle_session_ends(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        config(['panel.session_minutes' => 30]);

        $this->actingAs($user)
            ->withSession(['panel_last_seen' => now()->subHours(2)->timestamp])
            ->get('/')
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_an_active_session_stays_open(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        config(['panel.session_minutes' => 30]);

        $this->actingAs($user)
            ->withSession(['panel_last_seen' => now()->timestamp])
            ->get('/')
            ->assertOk();

        $this->assertAuthenticatedAs($user->fresh());
    }

    public function test_the_certificate_page_shows_for_an_admin(): void
    {
        $certificate = Mockery::mock(PanelCertificate::class);
        $certificate->shouldReceive('status')->andReturn([
            'present' => true,
            'subject' => 'CN = 10.0.244.130',
            'issuer' => 'CN = 10.0.244.130',
            'until' => 'Dec 20 12:00:00 2028 GMT',
            'days' => 700,
            'self_signed' => true,
            'hostname' => '',
        ]);
        $this->app->instance(PanelCertificate::class, $certificate);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.certificate.index'))
            ->assertOk()
            ->assertSee('self-signed')
            ->assertSee("Ask Let's Encrypt", false);
    }

    public function test_an_operator_cannot_open_the_certificate_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('admin.certificate.index'))
            ->assertForbidden();
    }

    public function test_a_certificate_without_a_matching_key_is_refused(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.certificate.index'))
            ->post(route('admin.certificate.store'), [
                'certificate' => 'not a certificate',
                'key' => 'not a key',
            ])
            ->assertSessionHas('error');
    }

    public function test_a_backup_can_be_checked(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);
        $backup = Backup::create([
            'filename' => 'site-example.com-20261220-030000.tar.gz',
            'kind' => 'site',
            'website_id' => $site->id,
            'size' => 2048,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('backup:verify', $backup->filename)
            ->andReturn('{"ok": true, "entries": 12, "files": 10, "databases": 1, "tables": 4, "bytes": 2048}');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('backups.verify', $backup))
            ->assertSessionHas('status');

        $this->assertNotNull($backup->fresh()->verified_at);
    }

    public function test_the_backup_service_checks_the_archive(): void
    {
        $backup = Backup::create([
            'filename' => 'full-20261220-030000.tar.gz',
            'kind' => 'full',
            'size' => 4096,
        ]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('backup:verify', $backup->filename)
            ->andReturn('{"ok": true, "entries": 20, "files": 18, "databases": 2, "tables": 9, "bytes": 4096}');
        $this->app->instance(PanelHelper::class, $helper);

        $result = app(BackupService::class)->verify($backup);

        $this->assertSame(18, $result['files']);
        $this->assertSame(2, $result['databases']);
        $this->assertNotNull($backup->fresh()->verified_at);
    }

    public function test_the_accounts_page_shows_the_quota_state(): void
    {
        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->andReturn([
            'fstype' => 'ext4',
            'tools' => true,
            'mounted' => false,
            'active' => false,
        ]);
        $this->app->instance(DiskQuota::class, $quota);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('accounts.index'))
            ->assertOk()
            ->assertSee('Turn the disk quota on');
    }

    public function test_an_admin_can_apply_the_disk_limits(): void
    {
        $package = HostingPackage::default();
        $user = User::factory()->create(['role' => 'operator', 'package_id' => $package->id, 'domain' => 'example.com']);
        $this->site($user);

        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('applyForAccount')->once()->andReturn(1);
        $this->app->instance(DiskQuota::class, $quota);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('accounts.index'))
            ->post(route('admin.quota.apply'))
            ->assertSessionHas('status');
    }

    public function test_the_quota_command_stops_when_the_quota_is_off(): void
    {
        $quota = Mockery::mock(DiskQuota::class);
        $quota->shouldReceive('status')->once()->andReturn([
            'fstype' => 'ext4',
            'tools' => true,
            'mounted' => false,
            'active' => false,
        ]);
        $quota->shouldNotReceive('applyForAccount');
        $this->app->instance(DiskQuota::class, $quota);

        $this->artisan('panel:quota')->assertSuccessful();
    }
}
