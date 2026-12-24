<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailingList;
use App\Models\PanelSetting;
use App\Models\User;
use App\Models\Website;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailToolsTest extends TestCase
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

    private function site(User $user, string $domain = 'example.com'): Website
    {
        return Website::create([
            'domain' => $domain,
            'document_root' => '/var/www/'.$domain.'/public_html',
            'user_id' => $user->id,
        ]);
    }

    private function mailbox(User $user, Website $site, string $local = 'info'): Mailbox
    {
        return Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => $local.'@'.$site->domain,
            'password' => crypt('Mail-password-1', '$6$abcdefgh'),
            'quota_mb' => 1024,
            'active' => true,
        ]);
    }

    public function test_every_email_tool_page_opens(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->mailbox($user, $site);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn('0');
            $mock->shouldReceive('runInput')->andReturn('ok');
        });

        $pages = [
            'mail.forwarders',
            'mail.routing',
            'mail.autoresponders',
            'mail.default-address',
            'mail.lists',
            'mail.track-delivery',
            'mail.global-filters',
            'mail.email-filters',
            'mail.deliverability',
            'mail.address-importer',
            'mail.spam-filters',
            'mail.encryption',
            'mail.boxtrapper',
            'mail.calendars-config',
            'mail.calendars-sharing',
            'mail.calendars-management',
            'mail.email-disk-usage',
        ];

        foreach ($pages as $name) {
            $this->actingAs($user)
                ->get(route($name))
                ->assertOk()
                ->assertDontSee('Email tools');
        }
    }

    public function test_the_mail_routing_of_a_domain_is_saved(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $this->actingAs($user)
            ->from(route('mail.routing'))
            ->post(route('mail.routing.save', $site), ['routing' => 'remote'])
            ->assertRedirect(route('mail.routing'));

        $this->assertDatabaseHas('mail_domains', [
            'website_id' => $site->id,
            'domain' => 'example.com',
            'routing' => 'remote',
        ]);
        $this->assertDatabaseHas('activity_logs', ['action' => 'mail.routing']);
    }

    public function test_the_forwarders_page_hides_the_default_address(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => 'sales@example.com',
            'destination' => 'owner@example.net',
        ]);
        MailAlias::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'alias' => '@example.com',
            'destination' => 'catchall@example.net',
        ]);

        $this->actingAs($user)
            ->get(route('mail.forwarders'))
            ->assertOk()
            ->assertSee('sales@example.com')
            ->assertDontSee('catchall@example.net');
    }

    public function test_a_mailing_list_takes_members(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $this->actingAs($user)
            ->post(route('mail.lists.store'), ['website_id' => $site->id, 'local' => 'news'])
            ->assertSessionHas('status');

        $list = MailingList::where('address', 'news@example.com')->firstOrFail();

        $this->actingAs($user)
            ->post(route('mail.lists.members.store', $list), ['member' => 'member@example.net'])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('mail_list_members', ['mail_list_id' => $list->id, 'member' => 'member@example.net']);

        $member = $list->members()->firstOrFail();

        $this->actingAs($user)
            ->delete(route('mail.lists.members.destroy', $member))
            ->assertSessionHas('status');

        $this->assertDatabaseCount('mail_list_members', 0);
    }

    public function test_a_mailbox_filter_is_written_to_the_sieve_script(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $mailbox = $this->mailbox($user, $site);

        $script = '';

        $this->mock(PanelHelper::class, function ($mock) use (&$script) {
            $mock->shouldReceive('runInput')->once()->andReturnUsing(function (string $input) use (&$script) {
                $script = $input;

                return 'ok';
            });
        });

        $this->actingAs($user)
            ->post(route('mail.filters.store'), [
                'mailbox_id' => $mailbox->id,
                'field' => 'from',
                'operator' => 'contains',
                'value' => 'newsletter',
                'action' => 'move',
                'target' => 'News',
            ])
            ->assertRedirect(route('mail.email-filters', ['mailbox' => $mailbox->id]));

        $this->assertDatabaseHas('mail_filters', ['mailbox_id' => $mailbox->id, 'value' => 'newsletter']);
        $this->assertStringContainsString('address :contains "From" "newsletter"', $script);
        $this->assertStringContainsString('fileinto :create "News"', $script);
    }

    public function test_boxtrapper_holds_mail_from_unknown_senders(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $mailbox = $this->mailbox($user, $site);

        $script = '';

        $this->mock(PanelHelper::class, function ($mock) use (&$script) {
            $mock->shouldReceive('runInput')->once()->andReturnUsing(function (string $input) use (&$script) {
                $script = $input;

                return 'ok';
            });
        });

        $this->actingAs($user)
            ->post(route('mail.boxtrapper.save', $mailbox), [
                'enabled' => '1',
                'senders' => "friend@example.net\nnewsletter.example",
            ])
            ->assertSessionHas('status');

        $mailbox->refresh();
        $this->assertTrue($mailbox->boxtrapper_enabled);
        $this->assertStringContainsString('friend@example.net', (string) $mailbox->boxtrapper_senders);
        $this->assertStringContainsString('fileinto :create "BoxTrapper"', $script);
        $this->assertStringContainsString('address :is "From" "friend@example.net"', $script);
    }

    public function test_the_address_importer_adds_forwarders(): void
    {
        $user = $this->account();
        $this->site($user);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn('0');
            $mock->shouldReceive('runInput')->andReturn('ok');
        });

        $this->actingAs($user)
            ->post(route('mail.address-importer.import'), [
                'addresses' => "sales@example.com,owner@example.net\nthis line is wrong",
            ])
            ->assertSessionHas('import_results');

        $this->assertDatabaseHas('mail_aliases', [
            'alias' => 'sales@example.com',
            'destination' => 'owner@example.net',
        ]);
        $this->assertDatabaseCount('mail_aliases', 1);
    }

    public function test_a_calendar_password_is_saved_and_shared(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $owner = $this->mailbox($user, $site, 'info');
        $other = $this->mailbox($user, $site, 'team');

        PanelSetting::put('dav_url', 'http://panel.example.com/dav');

        $calls = [];

        $this->mock(PanelHelper::class, function ($mock) use (&$calls) {
            $mock->shouldReceive('runInput')->andReturnUsing(function (string $input, string ...$args) use (&$calls) {
                $calls[] = [$input, $args];

                return 'ok';
            });
        });

        $this->actingAs($user)
            ->post(route('mail.calendars-config.password', $owner), ['password' => 'Calendar-pass-1'])
            ->assertSessionHas('status');

        $this->assertSame('Calendar-pass-1', $owner->refresh()->dav_password);
        $this->assertSame('dav:password', $calls[0][1][0]);

        $this->actingAs($user)
            ->post(route('mail.calendars-sharing.store'), [
                'owner_email' => 'info@example.com',
                'collection' => 'calendar',
                'grantee' => 'team@example.com',
                'access' => 'write',
            ])
            ->assertSessionHas('status');

        $this->assertDatabaseHas('dav_shares', [
            'owner_email' => 'info@example.com',
            'collection' => 'calendar',
            'grantee' => 'team@example.com',
            'access' => 'write',
        ]);

        $last = end($calls);
        $this->assertSame('dav:access', $last[1][0]);
        $this->assertStringContainsString('share|info@example.com|calendar|team@example.com|write', $last[0]);
    }

    public function test_track_delivery_shows_only_the_lines_of_own_domains(): void
    {
        $user = $this->account();
        $this->site($user);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')->with('mail:log')->andReturn(
                "postfix/smtp: to=<info@example.com>, relay=mail.example.com, status=sent\n"
                .'postfix/smtp: to=<other@another.test>, status=sent'
            );
        });

        $this->actingAs($user)
            ->get(route('mail.track-delivery'))
            ->assertOk()
            ->assertSee('info@example.com')
            ->assertDontSee('other@another.test');
    }

    public function test_an_admin_opens_the_email_tools(): void
    {
        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('run')->andReturn('0');
        });

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get(route('admin.mail.routing'))
            ->assertOk()
            ->assertDontSee('Email tools');
    }

    public function test_the_helper_and_the_installer_carry_the_new_mail_parts(): void
    {
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));
        $installer = (string) file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('mail:refresh)', $helper);
        $this->assertStringContainsString('mail:filters)', $helper);
        $this->assertStringContainsString('dav:install)', $helper);
        $this->assertStringContainsString('dav:password)', $helper);
        $this->assertStringContainsString('dav:access)', $helper);
        $this->assertStringContainsString('sieve_before = /etc/freenetly/sieve', $helper);
        $this->assertStringContainsString('mail_lists', $helper);
        $this->assertStringContainsString('dovecot-sieve', $installer);
        $this->assertStringContainsString('"$HELPER" mail:refresh', $installer);
    }
}
