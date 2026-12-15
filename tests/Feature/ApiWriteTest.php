<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\DnsZone;
use App\Models\HostingPackage;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use App\Services\ApacheSites;
use App\Services\DnsZones;
use App\Services\MailAccounts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class ApiWriteTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: array<string, string>}
     */
    private function token(array $over = []): array
    {
        $user = User::factory()->create($over + [
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        [, $plain] = ApiToken::issue($user, 'scripts');

        return [$user, ['Authorization' => 'Bearer '.$plain]];
    }

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    public function test_a_token_makes_a_website(): void
    {
        [$user, $headers] = $this->token();

        $sites = Mockery::mock(ApacheSites::class);
        $sites->shouldReceive('exists')->andReturnFalse();
        $sites->shouldReceive('create')->once()->with('api.example.com', '8.3');
        $sites->shouldReceive('documentRoot')->with('api.example.com')
            ->andReturn('/var/www/api.example.com/public_html');
        $this->app->instance(ApacheSites::class, $sites);

        $dns = Mockery::mock(DnsZones::class);
        $dns->shouldReceive('createIfMissing')->andReturn(new DnsZone(['domain' => 'api.example.com']));
        $this->app->instance(DnsZones::class, $dns);

        $this->withHeaders($headers)
            ->postJson('/api/v1/sites', ['domain' => 'api.example.com', 'php_version' => '8.3'])
            ->assertStatus(201)
            ->assertJsonPath('data.domain', 'api.example.com');

        $this->assertDatabaseHas('websites', ['domain' => 'api.example.com', 'user_id' => $user->id]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'api.site.create']);
    }

    public function test_a_token_stops_at_the_addon_limit(): void
    {
        $package = HostingPackage::create([
            'name' => 'One site',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 1,
            'mysql_databases' => 1,
            'addon_domains' => 0,
            'parked_domains' => 0,
            'mailboxes' => 1,
            'mail_aliases' => 1,
        ]);

        [$user, $headers] = $this->token(['package_id' => $package->id]);
        $this->site($user);

        $this->withHeaders($headers)
            ->postJson('/api/v1/sites', ['domain' => 'api.example.com', 'php_version' => '8.3'])
            ->assertStatus(422);

        $this->assertDatabaseMissing('websites', ['domain' => 'api.example.com']);
    }

    public function test_a_token_makes_a_mailbox(): void
    {
        [$user, $headers] = $this->token();
        $site = $this->site($user);

        $mail = Mockery::mock(MailAccounts::class);
        $mail->shouldReceive('create')->once()->andReturnUsing(fn () => Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'api@example.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]));
        $this->app->instance(MailAccounts::class, $mail);

        $this->withHeaders($headers)
            ->postJson('/api/v1/mailboxes', [
                'website_id' => $site->id,
                'local' => 'api',
                'password' => 'Api-password123',
                'quota_mb' => 256,
            ])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'api@example.com');

        $this->assertDatabaseHas('activity_logs', ['action' => 'api.mail.create']);
    }

    public function test_a_token_cannot_make_a_mailbox_where_an_alias_exists(): void
    {
        [$user, $headers] = $this->token();
        $site = $this->site($user);

        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => 'sales@example.com',
            'destination' => 'owner@example.net',
        ]);

        $mail = Mockery::mock(MailAccounts::class);
        $mail->shouldNotReceive('create');
        $this->app->instance(MailAccounts::class, $mail);

        $this->withHeaders($headers)
            ->postJson('/api/v1/mailboxes', [
                'website_id' => $site->id,
                'local' => 'sales',
                'password' => 'Api-password123',
                'quota_mb' => 256,
            ])
            ->assertStatus(422);

        $this->assertDatabaseCount('mailboxes', 0);
    }

    public function test_a_short_mailbox_password_is_refused(): void
    {
        [$user, $headers] = $this->token();
        $site = $this->site($user);

        $this->withHeaders($headers)
            ->postJson('/api/v1/mailboxes', [
                'website_id' => $site->id,
                'local' => 'api',
                'password' => 'short1',
                'quota_mb' => 256,
            ])
            ->assertStatus(422);
    }

    public function test_a_token_removes_an_own_mailbox(): void
    {
        [$user, $headers] = $this->token();
        $site = $this->site($user);
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'api@example.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $mail = Mockery::mock(MailAccounts::class);
        $mail->shouldReceive('delete')->once();
        $this->app->instance(MailAccounts::class, $mail);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/mailboxes/'.$mailbox->id)
            ->assertOk();
    }

    public function test_a_token_cannot_remove_the_mailbox_of_another_account(): void
    {
        [$user, $headers] = $this->token();
        $other = User::factory()->create(['role' => 'operator']);
        $mailbox = Mailbox::create([
            'website_id' => $this->site($other, 'other.com')->id,
            'user_id' => $other->id,
            'email' => 'info@other.com',
            'password' => 'x',
            'quota_mb' => 256,
        ]);

        $mail = Mockery::mock(MailAccounts::class);
        $mail->shouldNotReceive('delete');
        $this->app->instance(MailAccounts::class, $mail);

        $this->withHeaders($headers)
            ->deleteJson('/api/v1/mailboxes/'.$mailbox->id)
            ->assertNotFound();
    }
}
