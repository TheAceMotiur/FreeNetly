<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\PanelSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\PanelHelper;
use App\Services\WebmailInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class MailExtrasTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $domain = 'example.com'): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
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

    public function test_a_catch_all_address_is_set(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->twice()->andReturn('The zone is saved.');
        });

        $this->actingAs($user)
            ->post(route('mail.catch-all'), [
                'website_id' => $site->id,
                'destination' => 'inbox@example.net',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('mail_aliases', [
            'alias' => '@example.com',
            'destination' => 'inbox@example.net',
            'website_id' => $site->id,
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'mail.catch-all']);
        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
        $this->assertDatabaseHas('dns_records', [
            'name' => '@',
            'type' => 'MX',
            'content' => 'mail.example.com',
        ]);
    }

    public function test_an_alias_publishes_the_mail_dns_records(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->twice()->andReturn('The zone is saved.');
        });

        $this->actingAs($user)
            ->post(route('mail.aliases.store'), [
                'website_id' => $site->id,
                'local' => 'sales',
                'destination' => 'owner@example.net',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('mail_aliases', [
            'alias' => 'sales@example.com',
            'destination' => 'owner@example.net',
        ]);
        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
        $this->assertDatabaseHas('dns_records', [
            'name' => '@',
            'type' => 'TXT',
            'content' => 'v=spf1 a mx ~all',
        ]);
    }

    public function test_a_mailbox_can_be_turned_off_and_on(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'x',
            'quota_mb' => 256,
            'active' => true,
        ]);

        $this->actingAs($user)
            ->post(route('mail.toggle', $mailbox))
            ->assertSessionHas('status');

        $this->assertFalse($mailbox->fresh()->active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'mail.toggle']);

        $this->actingAs($user)
            ->post(route('mail.toggle', $mailbox))
            ->assertSessionHas('status');

        $this->assertTrue($mailbox->fresh()->active);
    }

    public function test_a_catch_all_counts_as_an_alias_for_the_package(): void
    {
        $package = HostingPackage::create([
            'name' => 'No alias',
            'disk_mb' => 1024,
            'bandwidth_mb' => 51200,
            'ftp_accounts' => 1,
            'mysql_databases' => 1,
            'addon_domains' => 1,
            'parked_domains' => 1,
            'mailboxes' => 1,
            'mail_aliases' => 0,
        ]);
        $user = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => $package->id,
        ]);
        $site = $this->site($user, 'example.com');

        $this->actingAs($user)
            ->from(route('mail.index'))
            ->post(route('mail.catch-all'), [
                'website_id' => $site->id,
                'destination' => 'inbox@example.net',
            ])
            ->assertSessionHas('error');

        $this->assertDatabaseCount('mail_aliases', 0);
    }

    public function test_a_catch_all_address_can_be_removed(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');

        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => '@example.com',
            'destination' => 'inbox@example.net',
        ]);

        $this->actingAs($user)
            ->delete(route('mail.catch-all.delete', $site))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mail_aliases', 0);
    }

    public function test_another_account_cannot_set_the_catch_all(): void
    {
        $owner = $this->account('owner.com');
        $site = $this->site($owner, 'owner.com');
        $other = $this->account('other.com');

        $this->actingAs($other)
            ->post(route('mail.catch-all'), [
                'website_id' => $site->id,
                'destination' => 'other@example.net',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('mail_aliases', 0);
    }

    public function test_the_webmail_button_signs_the_mailbox_in(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'x',
            'webmail_password' => 'Secret123456',
            'quota_mb' => 256,
            'active' => true,
        ]);

        PanelSetting::put(WebmailInstaller::SETTING, 'https://mail.example.com/webmail');

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')
                ->once()
                ->with(Mockery::on(function (string $input): bool {
                    $lines = explode("\n", $input);

                    return $lines[0] === 'info@example.com'
                        && $lines[1] === 'Secret123456'
                        && isset($lines[2]) && ctype_digit($lines[2])
                        && (int) $lines[2] > time();
                }), 'webmail:token', Mockery::pattern('/^[a-f0-9]{48}$/'))
                ->andReturn('The webmail token is saved.');
        });

        $response = $this->actingAs($user)->get(route('mail.webmail', $mailbox));

        $response->assertRedirect();
        $target = (string) $response->headers->get('Location');

        $this->assertStringStartsWith(
            'https://mail.example.com/webmail/?_task=login&_freenetly=',
            $target,
        );

        parse_str((string) parse_url($target, PHP_URL_QUERY), $query);
        $code = (string) $query['_freenetly'];

        $this->assertMatchesRegularExpression('/^[a-f0-9]{48}$/', $code);
        $this->assertStringNotContainsString('Secret123456', $target);
        $this->assertStringNotContainsString('info%40example.com', $target);
        $this->assertStringNotContainsString('info@example.com', $target);

        $this->assertDatabaseHas('activity_logs', ['action' => 'mail.webmail']);
    }

    public function test_another_account_cannot_open_the_webmail_of_a_mailbox(): void
    {
        $owner = $this->account('owner.com');
        $site = $this->site($owner, 'owner.com');
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $owner->id,
            'email' => 'info@owner.com',
            'password' => 'x',
            'webmail_password' => 'Secret123456',
            'quota_mb' => 256,
            'active' => true,
        ]);
        $other = $this->account('other.com');

        $this->actingAs($other)
            ->get(route('mail.webmail', $mailbox))
            ->assertForbidden();
    }

    public function test_the_webmail_button_asks_for_a_new_password_when_the_panel_has_none(): void
    {
        $user = $this->account();
        $site = $this->site($user, 'example.com');
        $mailbox = Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => 'x',
            'quota_mb' => 256,
            'active' => true,
        ]);

        PanelSetting::put(WebmailInstaller::SETTING, 'https://mail.example.com/webmail');

        $this->actingAs($user)
            ->get(route('mail.webmail', $mailbox))
            ->assertRedirect(route('mail.index'))
            ->assertSessionHas('error');
    }
}
