<?php

namespace Tests\Feature;

use App\Models\Backup;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\BackupService;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MailAndStagingTest extends TestCase
{
    use RefreshDatabase;

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'system_user' => 'site_test',
            'user_id' => $user->id,
        ]);
    }

    public function test_an_operator_can_open_the_mail_page(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/mail')
            ->assertOk()
            ->assertSee('Add a mailbox');
    }

    public function test_an_operator_cannot_open_the_admin_mail_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/admin/mail')
            ->assertForbidden();
    }

    public function test_an_admin_can_open_the_admin_mail_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin/mail')
            ->assertOk()
            ->assertSee('Add a mailbox');
    }

    public function test_a_mailbox_is_created_with_a_hash_and_dns_records(): void
    {
        $user = User::factory()->create();
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('mail:create', 'info@example.com')->andReturn('ok');
        // Once for the zone, once more after the MX, SPF and DMARC records.
        $helper->shouldReceive('runInput')->twice()->andReturn('ok');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)->post('/mail', [
            'website_id' => $site->id,
            'local' => 'info',
            'password' => 'mail-password-1',
            'quota_mb' => 512,
        ])->assertRedirect(route('mail.index'));

        $mailbox = Mailbox::where('email', 'info@example.com')->firstOrFail();

        $this->assertStringStartsWith('$6$', $mailbox->password);
        $this->assertSame(512, $mailbox->quota_mb);
        $this->assertDatabaseHas('dns_records', ['name' => '@', 'type' => 'MX', 'content' => 'mail.example.com']);
        $this->assertDatabaseHas('dns_records', ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all']);
    }

    public function test_an_account_cannot_delete_another_mailbox(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $mailbox = Mailbox::create([
            'website_id' => $this->site($owner)->id,
            'user_id' => $owner->id,
            'email' => 'info@example.com',
            'password' => '$6$test',
            'quota_mb' => 512,
        ]);

        $this->actingAs($other)->delete('/mail/'.$mailbox->id)->assertForbidden();
        $this->assertDatabaseHas('mailboxes', ['id' => $mailbox->id]);
    }

    public function test_an_alias_can_be_added(): void
    {
        $user = User::factory()->create();
        $site = $this->site($user);

        $this->actingAs($user)->post('/mail/aliases', [
            'website_id' => $site->id,
            'local' => 'sales',
            'destination' => 'owner@example.net',
        ])->assertRedirect(route('mail.index'));

        $this->assertDatabaseHas('mail_aliases', [
            'alias' => 'sales@example.com',
            'destination' => 'owner@example.net',
        ]);
    }

    public function test_a_staging_site_can_be_pushed_to_live(): void
    {
        $user = User::factory()->create();
        $live = $this->site($user);
        $staging = Website::create([
            'domain' => 'staging.example.com',
            'document_root' => '/var/www/staging.example.com/public_html',
            'system_user' => 'site_stage',
            'user_id' => $user->id,
            'staging_source_id' => $live->id,
        ]);

        $backups = Mockery::mock(BackupService::class);
        $backups->shouldReceive('createSite')->once()->andReturn(Backup::create([
            'filename' => 'site-example.com-20260101-000000.tar.gz',
            'kind' => 'site',
            'website_id' => $live->id,
            'size' => 10,
        ]));
        $this->app->instance(BackupService::class, $backups);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('site:push', 'example.com', 'staging.example.com')->andReturn('ok');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)->post('/websites/'.$staging->id.'/push')
            ->assertRedirect(route('websites.index'))
            ->assertSessionHas('status');
    }
}
