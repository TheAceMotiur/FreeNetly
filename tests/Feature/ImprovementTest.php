<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\ManagedDatabase;
use App\Models\SiteRule;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\BackupService;
use App\Services\MailDelivery;
use App\Services\ManagedDatabases;
use App\Services\PanelHelper;
use App\Services\SiteRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ImprovementTest extends TestCase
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

    public function test_a_staging_copy_can_take_the_database(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $sites->shouldReceive('create')->once();
        $sites->shouldReceive('configurePhp')->once();
        $sites->shouldReceive('documentRoot')->andReturn('/var/www/staging.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $databases = Mockery::mock(ManagedDatabases::class);
        $databases->shouldReceive('create')->once()->andReturn('GeneratedPass1');
        $databases->shouldReceive('username')->andReturn('stg_u');
        $this->app->instance(ManagedDatabases::class, $databases);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:clone', 'example.com', 'staging.example.com');
        $helper->shouldReceive('run')->once()->withArgs(fn (...$args) => $args[0] === 'db:copy' && $args[1] === 'shop');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.staging', $site), [
                'domain' => 'staging.example.com',
                'database_id' => $database->id,
            ])
            ->assertSessionHas('status');

        $copy = Website::where('domain', 'staging.example.com')->firstOrFail();
        $this->assertSame('shop', $copy->source_database);
        $this->assertNotNull($copy->staging_database);
        $this->assertDatabaseHas('managed_databases', ['name' => $copy->staging_database]);
    }

    public function test_a_push_can_copy_the_database_and_can_be_undone(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $live = $this->site($user);
        $copy = $this->site($user, 'staging.example.com');
        $copy->update([
            'staging_source_id' => $live->id,
            'staging_database' => 'stg_shop',
            'source_database' => 'shop',
        ]);

        $backup = Backup::create(['filename' => 'site-example.com-20261221-030000.tar.gz', 'kind' => 'site', 'website_id' => $live->id, 'size' => 10]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('createSite')->once()->andReturn($backup);
        $backups->shouldReceive('restore')->once()->withArgs(fn ($row) => $row->is($backup));
        $this->app->instance(BackupService::class, $backups);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->with('site:push', 'example.com', 'staging.example.com')->once();
        $helper->shouldReceive('run')->with('db:dump', 'shop')->once()->andReturn('db-shop-20261221-030000.sql');
        $helper->shouldReceive('run')->with('db:copy', 'stg_shop', 'shop')->once();
        $helper->shouldReceive('run')->with('db:restore', 'db-shop-20261221-030000.sql', 'shop')->once();
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->post(route('websites.push', $copy), ['database' => '1'])
            ->assertSessionHas('status');

        $live->refresh();
        $this->assertSame('db-shop-20261221-030000.sql', $live->last_push_db_dump);
        $this->assertSame($backup->filename, $live->last_push_backup);
        $this->assertNotNull($live->last_push_at);

        $this->actingAs($user)
            ->post(route('websites.rollback', $live))
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');

        $this->assertNull($live->fresh()->last_push_at);
    }

    public function test_a_site_rule_can_be_added_and_shown(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        $rules = Mockery::mock(SiteRules::class);
        $rules->shouldReceive('add')->once()->withArgs(fn ($row, $kind, $path, $target, $code) => $kind === 'redirect' && $path === '/old' && $code === 301);
        $this->app->instance(SiteRules::class, $rules);

        $this->actingAs($user)
            ->post(route('websites.tools.store', $site), [
                'kind' => 'redirect',
                'path' => '/old',
                'target' => 'https://example.com/new',
                'code' => 301,
            ])
            ->assertRedirect(route('websites.tools', $site));

        SiteRule::create(['website_id' => $site->id, 'kind' => 'deny', 'path' => '203.0.113.10', 'code' => 0]);

        $this->actingAs($user)
            ->get(route('websites.tools', $site))
            ->assertOk()
            ->assertSee('203.0.113.10');
    }

    public function test_a_bad_rule_is_refused(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = $this->site($user);

        $this->actingAs($user)
            ->from(route('websites.tools', $site))
            ->post(route('websites.tools.store', $site), [
                'kind' => 'redirect',
                'path' => '/old',
                'target' => 'https://example.com/new',
                'code' => 200,
            ])
            ->assertSessionHasErrors('code');
    }

    public function test_old_backups_are_removed(): void
    {
        config(['panel.backup_keep_days' => 14]);

        $old = Backup::create(['filename' => 'full-old.tar.gz', 'kind' => 'full', 'size' => 1]);
        $old->forceFill(['created_at' => now()->subDays(30)])->save();

        Backup::create(['filename' => 'full-new.tar.gz', 'kind' => 'full', 'size' => 1]);

        $removed = app(BackupService::class)->prune();

        $this->assertSame(1, $removed);
        $this->assertDatabaseMissing('backups', ['filename' => 'full-old.tar.gz']);
        $this->assertDatabaseHas('backups', ['filename' => 'full-new.tar.gz']);
    }

    public function test_orphaned_site_backups_are_removed(): void
    {
        $orphan = Backup::create(['filename' => 'site-gone.example.com-20261221-030000.tar.gz', 'kind' => 'site', 'website_id' => null, 'size' => 1]);
        $full = Backup::create(['filename' => 'full-20261221-030000.tar.gz', 'kind' => 'full', 'website_id' => null, 'size' => 1]);

        $removed = app(BackupService::class)->prune();

        $this->assertSame(1, $removed);
        $this->assertDatabaseMissing('backups', ['id' => $orphan->id]);
        $this->assertDatabaseHas('backups', ['id' => $full->id]);
    }

    public function test_the_backup_preview_shows_what_is_inside(): void
    {
        $backup = Backup::create(['filename' => 'full-20261221-030000.tar.gz', 'kind' => 'full', 'size' => 10]);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('backup:list', $backup->filename)
            ->andReturn('{"ok": true, "entries": 20, "files": 18, "domains": ["example.com"], "databases": ["shop"]}');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.backups.preview', $backup))
            ->assertOk()
            ->assertSee('example.com')
            ->assertSee('shop');
    }

    public function test_an_offsite_copy_without_a_command_says_so(): void
    {
        config(['panel.offsite_command' => '']);

        $backup = Backup::create(['filename' => 'full-20261221-040000.tar.gz', 'kind' => 'full', 'size' => 10]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->from(route('admin.backups.index'))
            ->post(route('admin.backups.offsite', $backup))
            ->assertSessionHas('error');

        $this->assertNull($backup->fresh()->offsite_at);
    }

    public function test_the_mail_delivery_page_shows_the_queue_and_the_checks(): void
    {
        $mail = Mockery::mock(MailDelivery::class);
        $mail->shouldReceive('domains')->andReturn([
            ['domain' => 'example.com', 'checks' => [
                ['name' => 'MX record', 'ok' => true, 'found' => 'mail.example.com', 'hint' => 'Add an MX record.'],
                ['name' => 'SPF record', 'ok' => false, 'found' => 'none', 'hint' => 'Add a TXT record: v=spf1 a mx -all'],
            ]],
        ]);
        $mail->shouldReceive('queue')->andReturn('Mail queue is empty');
        $this->app->instance(MailDelivery::class, $mail);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.mail-delivery.index'))
            ->assertOk()
            ->assertSee('mail.example.com')
            ->assertSee('Mail queue is empty')
            ->assertSee('missing');
    }

    public function test_an_operator_cannot_open_mail_delivery(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('admin.mail-delivery.index'))
            ->assertForbidden();
    }
}
