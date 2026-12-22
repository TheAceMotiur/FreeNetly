<?php

namespace Tests\Feature;

use App\Models\FtpAccount;
use App\Models\HostingPackage;
use App\Models\User;
use App\Models\Website;
use App\Services\FtpAccounts;
use App\Services\PanelHelper;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class FtpToolsTest extends TestCase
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

    private function ftpAccount(User $user, Website $site, string $username = 'ftp_files_ab12'): FtpAccount
    {
        return FtpAccount::create([
            'user_id' => $user->id,
            'website_id' => $site->id,
            'username' => $username,
            'home' => '/var/www/'.$site->domain,
        ]);
    }

    public function test_the_dashboard_lists_all_ftp_tools(): void
    {
        $this->actingAs($this->account())
            ->get('/')
            ->assertOk()
            ->assertSeeInOrder([
                'Manage FTP',
                'Add FTP Account',
                'FTP Connections',
            ]);
    }

    public function test_the_sidebar_lists_all_ftp_tools(): void
    {
        $this->actingAs($this->account())
            ->get('/')
            ->assertOk()
            ->assertSee(route('ftp.index'), false)
            ->assertSee(route('ftp.add'), false)
            ->assertSee(route('ftp.connections'), false);
    }

    public function test_manage_ftp_lists_the_accounts_and_links_the_other_tools(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->ftpAccount($user, $site);

        $this->actingAs($user)
            ->get(route('ftp.index'))
            ->assertOk()
            ->assertSee('Manage FTP')
            ->assertSee('ftp_files_ab12')
            ->assertSee('Add FTP Account')
            ->assertSee('FTP Connections')
            ->assertSee(route('ftp.add'), false)
            ->assertSee(route('ftp.connections'), false);
    }

    public function test_the_add_ftp_account_page_has_the_form_and_the_limit(): void
    {
        $user = $this->account();
        $this->site($user);

        $this->actingAs($user)
            ->get(route('ftp.add'))
            ->assertOk()
            ->assertSee('Add an FTP account')
            ->assertSee(route('ftp.store'), false)
            ->assertSee('example.com')
            ->assertSee('name="username"', false)
            ->assertSee('name="password"', false)
            ->assertSee('FTP accounts used: 0 of');
    }

    public function test_the_add_ftp_account_page_stops_at_the_package_limit(): void
    {
        $user = $this->account();
        $package = HostingPackage::default();
        $package->update(['ftp_accounts' => 1]);
        $site = $this->site($user);
        $this->ftpAccount($user, $site);

        $this->actingAs($user)
            ->get(route('ftp.add'))
            ->assertOk()
            ->assertSee('all slots are in use')
            ->assertDontSee('<form method="POST" action="'.route('ftp.store').'">', false);
    }

    public function test_a_new_ftp_account_shows_the_login_on_the_manage_page(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        config(['panel.dns_ip' => '203.0.113.10']);

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldReceive('create')->once()->andReturnUsing(function (User $owner, Website $website, string $username, ?string $password): FtpAccount {
            $this->assertSame('ftp_files', $username);
            $this->assertSame('MySecret99', $password);

            $account = FtpAccount::create([
                'user_id' => $owner->id,
                'website_id' => $website->id,
                'username' => $username,
                'home' => '/var/www/'.$website->domain,
            ]);
            $account->setAttribute('password', $password);

            return $account;
        });
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->from(route('ftp.add'))
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'FTP_Files', 'password' => 'MySecret99'])
            ->assertRedirect(route('ftp.index'))
            ->assertSessionHas('ftp_login');

        $this->assertSame('MySecret99', session('ftp_login')['password']);
        $this->assertSame('203.0.113.10', session('ftp_login')['host']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'ftp.create']);
    }

    public function test_the_ftp_user_name_can_be_any_free_name(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->ftpAccount($user, $site, 'ftp_files');

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldReceive('create')->once()
            ->with(Mockery::type(User::class), Mockery::type(Website::class), 'files', null)
            ->andReturnUsing(function (User $owner, Website $website, string $username): FtpAccount {
                return FtpAccount::create([
                    'user_id' => $owner->id,
                    'website_id' => $website->id,
                    'username' => $username,
                    'home' => '/var/www/'.$website->domain,
                ]);
            });
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'files'])
            ->assertRedirect(route('ftp.index'));

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldNotReceive('create');
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->from(route('ftp.add'))
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'ftp_files'])
            ->assertRedirect(route('ftp.add'))
            ->assertSessionHasErrors('username');

        $this->actingAs($user)
            ->from(route('ftp.add'))
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'bad name!'])
            ->assertRedirect(route('ftp.add'))
            ->assertSessionHasErrors('username');
    }

    public function test_a_custom_ftp_password_needs_8_to_64_characters(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $ftp = Mockery::mock(FtpAccounts::class);
        $ftp->shouldNotReceive('create');
        $this->app->instance(FtpAccounts::class, $ftp);

        $this->actingAs($user)
            ->from(route('ftp.add'))
            ->post(route('ftp.store'), ['website_id' => $site->id, 'username' => 'ftp_files', 'password' => 'short'])
            ->assertRedirect(route('ftp.add'))
            ->assertSessionHasErrors('password');
    }

    public function test_the_service_uses_the_custom_user_and_password_or_makes_a_random_one(): void
    {
        $user = $this->account();
        $site = $this->site($user);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->once()
            ->with('MySecret99', 'ftp:create', 'shop', 'example.com')
            ->andReturn('The FTP account shop is ready.');
        $helper->shouldReceive('runInput')->once()
            ->with(Mockery::on(fn (string $password): bool => strlen($password) === 16 && ! str_contains($password, ':')), 'ftp:create', 'media', 'example.com')
            ->andReturn('The FTP account media is ready.');
        $this->app->instance(PanelHelper::class, $helper);

        $ftp = app(FtpAccounts::class);
        $account = $ftp->create($user, $site, 'shop', 'MySecret99');
        $this->assertSame('shop', $account->username);
        $this->assertSame('MySecret99', $account->getAttribute('password'));

        $random = $ftp->create($user, $site, 'media');
        $this->assertSame(16, strlen($random->getAttribute('password')));
    }

    public function test_a_password_can_be_set_to_a_custom_value_or_kept_random(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $account = $this->ftpAccount($user, $site, 'ftp_files');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')->once()
            ->with('MyNewPass77', 'ftp:passwd', 'ftp_files')
            ->andReturn('The FTP password is changed.');
        $helper->shouldReceive('runInput')->once()
            ->with(Mockery::on(fn (string $password): bool => strlen($password) === 16), 'ftp:passwd', 'ftp_files')
            ->andReturn('The FTP password is changed.');
        $this->app->instance(PanelHelper::class, $helper);

        $ftp = app(FtpAccounts::class);
        $this->assertSame('MyNewPass77', $ftp->resetPassword($account, 'MyNewPass77'));
        $this->assertSame(16, strlen($ftp->resetPassword($account)));
    }

    public function test_ftp_connections_lists_only_the_own_sessions(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->ftpAccount($user, $site, 'ftp_files_ab12');

        $other = $this->account('other.test');
        $otherSite = $this->site($other, 'other.test');
        $this->ftpAccount($other, $otherSite, 'ftp_other_cd34');
        $this->ftpAccount($user, $site, 'ftp_shop_ef56');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('ftp:connections')
            ->andReturn(
                "4101\tftp_files_ab12\t203.0.113.5\t75\n".
                "4102\tftp_other_cd34\t198.51.100.7\t300\n".
                "4103\tftp_shop_ef56\t203.0.113.9\t3700\n"
            );
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->get(route('ftp.connections'))
            ->assertOk()
            ->assertSee('FTP Connections')
            ->assertSee('ftp_files_ab12')
            ->assertSee('203.0.113.5')
            ->assertSee('1 min')
            ->assertSee('ftp_shop_ef56')
            ->assertSee('1 h 1 min')
            ->assertDontSee('ftp_other_cd34')
            ->assertDontSee('198.51.100.7');
    }

    public function test_ftp_connections_shows_an_empty_state_and_an_error(): void
    {
        $user = $this->account();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('ftp:connections')->andReturn('');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->get(route('ftp.connections'))
            ->assertOk()
            ->assertSee('No FTP connection is open now.');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()->with('ftp:connections')
            ->andThrow(new RuntimeException('The helper is not installed.'));
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->get(route('ftp.connections'))
            ->assertOk()
            ->assertSee('The FTP connections could not be read');
    }

    public function test_an_ftp_connection_can_be_closed(): void
    {
        $user = $this->account();
        $site = $this->site($user);
        $this->ftpAccount($user, $site);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('ftp:connections')
            ->andReturn("4101\tftp_files_ab12\t203.0.113.5\t75\n");
        $helper->shouldReceive('run')->once()
            ->with('ftp:disconnect', '4101')
            ->andReturn('The FTP connection of ftp_files_ab12 is closed.');
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->delete(route('ftp.disconnect', ['pid' => 4101]))
            ->assertRedirect(route('ftp.connections'))
            ->assertSessionHas('status');

        $this->assertDatabaseHas('activity_logs', ['action' => 'ftp.disconnect']);
    }

    public function test_an_account_cannot_close_the_connection_of_another_account(): void
    {
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');
        $this->ftpAccount($owner, $site, 'ftp_owner_ab12');
        $other = $this->account('other.test');

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('ftp:connections')
            ->andReturn("4201\tftp_owner_ab12\t203.0.113.5\t10\n");
        $helper->shouldNotReceive('run')->with('ftp:disconnect', Mockery::any());
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($other)
            ->delete(route('ftp.disconnect', ['pid' => 4201]))
            ->assertForbidden();
    }

    public function test_closing_a_connection_that_is_not_open_gives_a_message(): void
    {
        $user = $this->account();

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('ftp:connections')
            ->andReturn('');
        $helper->shouldNotReceive('run')->with('ftp:disconnect', Mockery::any());
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($user)
            ->delete(route('ftp.disconnect', ['pid' => 9999]))
            ->assertRedirect(route('ftp.connections'))
            ->assertSessionHas('error', 'That FTP connection is not open now.');
    }

    public function test_an_admin_sees_every_ftp_connection(): void
    {
        $owner = $this->account('owner.test');
        $site = $this->site($owner, 'owner.test');
        $this->ftpAccount($owner, $site, 'ftp_owner_ab12');
        $admin = User::factory()->create(['role' => 'admin']);

        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('run')->once()
            ->with('ftp:connections')
            ->andReturn("4301\tftp_owner_ab12\t203.0.113.5\t10\n");
        $this->app->instance(PanelHelper::class, $helper);

        $this->actingAs($admin)
            ->get(route('ftp.connections'))
            ->assertOk()
            ->assertSee('ftp_owner_ab12')
            ->assertSee('owner.test');
    }
}
