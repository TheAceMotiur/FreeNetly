<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\PanelSetting;
use App\Models\ParkedDomain;
use App\Models\User;
use App\Models\Website;
use App\Services\PanelHelper;
use App\Services\WebmailInstaller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertSee('Tools')
            ->assertSeeInOrder(['E-mail', 'Files', 'Database', 'Domains', 'Metrics'])
            ->assertSee('Statistics')
            ->assertSee('Services');
    }

    public function test_the_dashboard_shows_account_details_and_statistics(): void
    {
        config(['panel.dns_ip' => '203.0.113.10']);
        $package = HostingPackage::default();
        $user = User::factory()->create([
            'domain' => 'example.test',
            'package_id' => $package->id,
            'last_login_ip' => '198.51.100.7',
        ]);
        $site = Website::create([
            'domain' => 'example.test',
            'document_root' => '/var/www/example.test/public_html',
            'user_id' => $user->id,
        ]);
        ParkedDomain::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'domain' => 'alias.test',
        ]);

        $this->actingAs($user)
            ->get('/')
            ->assertOk()
            ->assertSee('Shared IP address')
            ->assertSee('203.0.113.10')
            ->assertSee('Home directory')
            ->assertSee('/var/www/example.test/public_html')
            ->assertSee('Last login IP')
            ->assertSee('198.51.100.7')
            ->assertSee('Alias domains')
            ->assertSee('1 / '.$package->parked_domains)
            ->assertSee('Disk usage')
            ->assertSee('Bandwidth');
    }

    public function test_admin_pages_move_to_the_admin_port(): void
    {
        config(['panel.enforce_ports' => true, 'panel.admin_port' => 2087]);

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin')
            ->assertRedirect('https://localhost:2087/admin');
    }

    public function test_user_pages_move_to_the_user_port(): void
    {
        config(['panel.enforce_ports' => true, 'panel.port' => 2083]);

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('https://localhost:2087/websites')
            ->assertRedirect('https://localhost:2083/websites');
    }

    public function test_an_operator_does_not_see_admin_tools(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/')
            ->assertOk()
            ->assertDontSee('Admin panel')
            ->assertDontSee('Packages');
    }

    public function test_the_dashboard_shows_the_webmail_address_from_the_panel_setting(): void
    {
        config(['panel.webmail_url' => '']);
        PanelSetting::put('webmail_url', 'https://mail.example.com/webmail');

        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/')
            ->assertOk()
            ->assertSee('https://mail.example.com/webmail');
    }

    public function test_an_admin_can_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin')
            ->assertOk()
            ->assertSeeInOrder(['Accounts', 'Domains and e-mail', 'Database', 'Server', 'Security', 'Maintenance'])
            ->assertSee('Server statistics')
            ->assertSee('Server information')
            ->assertSee('Service status')
            ->assertSee('Hosting packages')
            ->assertSee('Webmail (Roundcube)');
    }

    public function test_webmail_install_accepts_an_ip_address(): void
    {
        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runLong')
                ->once()
                ->with('webmail:install', '203.0.113.10')
                ->andReturn("http://203.0.113.10/webmail\nRoundcube is ready.");
        });

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.webmail.install'), ['host' => '203.0.113.10'])
            ->assertSessionHas('status');

        $this->assertSame('http://203.0.113.10/webmail', PanelSetting::get('webmail_url'));
    }

    public function test_roundcube_webmail_is_connected_to_the_local_mail_server(): void
    {
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));
        $installer = (string) file_get_contents(base_path('install.sh'));

        $this->assertStringContainsString('roundcube-sqlite3', $helper);
        $this->assertStringContainsString('roundcube-core roundcube-sqlite3', $helper);
        $this->assertStringContainsString('apt said', $helper);
        $this->assertStringContainsString("default_host'] = 'ssl://localhost:993'", $helper);
        $this->assertStringContainsString("imap_host'] = 'ssl://localhost:993'", $helper);
        $this->assertStringContainsString("smtp_server'] = 'tls://localhost:587'", $helper);
        $this->assertStringContainsString("smtp_host'] = 'tls://localhost:587'", $helper);
        $this->assertStringNotContainsString('$this->rcmail', $helper);
        $this->assertStringContainsString('rcmail::get_instance()->kill_session()', $helper);
        $this->assertStringContainsString('install -d -o root -g www-data -m 0750 "$token_dir"', $helper);
        $this->assertStringContainsString('it does not listen on port 993', $helper);
        $this->assertStringContainsString('repair_mail_server()', $helper);
        $this->assertStringContainsString('Dovecot did not start', $helper);
        $this->assertStringContainsString('99-freenetly-ssl.conf', $helper);
        $this->assertStringContainsString('postfix postfix/main_mailer_type select Internet Site', $helper);
        $this->assertStringContainsString('dovecot_is_24()', $helper);
        $this->assertStringContainsString('sql_driver = mysql', $helper);
        $this->assertStringContainsString('auth_username_format = %{user | lower}', $helper);
        $this->assertStringContainsString('ssl_server_cert_file = %s', $helper);
        $this->assertStringContainsString('mail_driver = maildir', $helper);
        $this->assertStringContainsString('mail_home = /var/mail/homes/%{user | domain}/%{user | username}', $helper);
        $this->assertStringContainsString('mail_path = /var/mail/vhosts/%{user | domain}/%{user | username}', $helper);
        $this->assertStringContainsString('mail_inbox_path = /var/mail/vhosts/%{user | domain}/%{user | username}', $helper);
        $this->assertStringContainsString('s/^[[:space:]]*(mail_driver|mail_home|mail_path|mail_inbox_path)[[:space:]]*=/# &/', $helper);
        $this->assertStringContainsString('quota_mb * 1048576 AS quota_storage_size', $helper);
        $this->assertStringContainsString('doveadm mailbox status -u', $helper);
        $this->assertStringContainsString('Dovecot cannot open the INBOX of', $helper);
        $this->assertStringContainsString('[ -S /var/spool/postfix/private/dovecot-lmtp ]', $helper);
        $this->assertStringContainsString('postconf -e "virtual_transport = virtual"', $helper);
        $this->assertStringContainsString('postconf -M "smtp/inet=smtp inet n - y - - smtpd"', $helper);
        $this->assertStringContainsString('inet_interfaces = all', $helper);
        $this->assertStringContainsString('probe_delivery()', $helper);
        $this->assertStringContainsString('Incoming mail to $test_email does not arrive.', $helper);
        $this->assertStringContainsString('ufw allow "$mail_port"', $helper);
        $this->assertStringContainsString('25/tcp 587/tcp 993/tcp 995/tcp; do', $helper);
        $this->assertStringContainsString('chown -R 5000:5000 /var/mail/vhosts /var/mail/homes', $helper);
        $this->assertStringContainsString('mkdir -p "$local_dir/cur" "$local_dir/new" "$local_dir/tmp"', $helper);
        $this->assertStringContainsString('rm -rf "/var/mail/homes/$domain/$local"', $helper);
        $this->assertStringContainsString('sieve_script freenetly', $helper);
        $this->assertStringContainsString('freenetly-webmail.conf', $helper);
        $this->assertStringContainsString('SetHandler "proxy:unix:/run/php/freenetly-panel.sock|fcgi://localhost"', $helper);
        $this->assertStringContainsString('<LocationMatch "^/webmail(/.*)?\\.php\\$">', $helper);
        $this->assertStringContainsString('Apache still sends the PHP code of Roundcube as text', $helper);
        $this->assertStringContainsString('/var/lib/roundcube/public_html', $helper);
        $this->assertStringContainsString('a2disconf roundcube', $helper);
        $this->assertStringContainsString('PHP-FPM cannot find the Roundcube index file', $helper);
        $this->assertStringContainsString('RewriteRule ^$ index.php', $helper);
        $this->assertStringContainsString('/var/lib/roundcube/plugins', $helper);
        $this->assertStringContainsString('if [ "$action" = "webmail:refresh" ]; then', $helper);
        $this->assertStringNotContainsString('if [ "${1:-}" = "refresh" ]; then', $helper);
        $this->assertStringContainsString("function_exists('array_first')", $helper);
        $this->assertStringContainsString('~E_STRICT', $helper);
        $this->assertStringContainsString('Roundcube returned HTTP', $helper);
        $this->assertStringContainsString('/var/log/apache2/error.log', $helper);
        $this->assertStringContainsString('/var/lib/roundcube/public_html/index.php', $installer);
        $this->assertStringContainsString('webmail:install', $installer);
        $this->assertStringContainsString('PANEL_WEBMAIL_URL', $installer);
        $this->assertStringContainsString('mail:repair)', $helper);
        $this->assertStringContainsString('"$HELPER" mail:repair', $installer);
        $this->assertStringContainsString('The mail server did not start', $installer);
        $this->assertStringContainsString('ufw allow 25/tcp', $installer);
        $this->assertStringContainsString('ufw allow 587/tcp', $installer);
    }

    public function test_an_admin_can_repair_webmail_from_mail_delivery(): void
    {
        $this->mock(WebmailInstaller::class, function ($mock) {
            $mock->shouldReceive('refresh')->once()->andReturn('Roundcube is ready in /usr/share/roundcube.');
        });

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.webmail.repair'))
            ->assertRedirect()
            ->assertSessionHas('status', 'Webmail setup is refreshed. Roundcube is ready in /usr/share/roundcube.');
    }

    public function test_a_failed_webmail_repair_shows_the_reason(): void
    {
        $this->mock(WebmailInstaller::class, function ($mock) {
            $mock->shouldReceive('refresh')->once()->andThrow(new \RuntimeException('Apache rejected the configuration.'));
        });

        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->post(route('admin.mail-delivery.webmail.repair'))
            ->assertRedirect()
            ->assertSessionHas('error', 'Webmail was not repaired: Apache rejected the configuration.');
    }

    public function test_a_panel_update_refreshes_the_webmail_sign_on_plugin(): void
    {
        $helper = (string) file_get_contents(base_path('deploy/freenetly-helper'));

        $this->assertStringContainsString('webmail:install|webmail:refresh)', $helper);
        $this->assertStringContainsString('freenetly_autologin', $helper);
        $this->assertStringContainsString('"$HELPER" webmail:refresh', $helper);
    }

    public function test_admin_panel_links_stay_on_the_admin_port(): void
    {
        $index = (string) tempnam(sys_get_temp_dir(), 'pma');
        config([
            'panel.enforce_ports' => true,
            'panel.port' => 2083,
            'panel.admin_port' => 2087,
            'panel.phpmyadmin_index' => $index,
        ]);

        try {
            $this->actingAs(User::factory()->create(['role' => 'admin']))
                ->get('https://localhost:2087/admin')
                ->assertOk()
                ->assertSee('https://localhost:2087/admin/php-selector')
                ->assertSee('https://localhost:2087/phpmyadmin-signon')
                ->assertDontSee(':2083');
        } finally {
            @unlink($index);
        }
    }

    public function test_an_operator_cannot_open_the_admin_php_selector(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get(route('admin.php-selector.index'))
            ->assertForbidden();
    }

    public function test_an_operator_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_the_phpmyadmin_link_shows_when_phpmyadmin_is_installed(): void
    {
        $index = (string) tempnam(sys_get_temp_dir(), 'pma');
        config(['panel.phpmyadmin_index' => $index]);

        try {
            $this->actingAs(User::factory()->create())
                ->get('/')
                ->assertOk()
                ->assertSee('phpMyAdmin');
        } finally {
            @unlink($index);
        }
    }

    public function test_the_phpmyadmin_link_is_hidden_when_phpmyadmin_is_missing(): void
    {
        config(['panel.phpmyadmin_index' => '/nonexistent/phpmyadmin/index.php']);

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertOk()
            ->assertDontSee('phpMyAdmin');
    }

    public function test_the_websites_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/websites')
            ->assertOk()
            ->assertSee('Add a website');
    }

    public function test_the_databases_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/databases')
            ->assertOk()
            ->assertSee('Add a database');
    }

    public function test_the_services_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/services')
            ->assertOk()
            ->assertSee('apache2')
            ->assertSee('mariadb');
    }
}
