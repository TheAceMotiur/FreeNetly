<?php

namespace Tests\Feature;

use App\Models\DnsZone;
use App\Models\User;
use App\Services\PanelHelper;
use App\Services\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_operator_cannot_open_admin_pages(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/users')->assertForbidden();
        $this->actingAs($operator)->get('/activity')->assertForbidden();
    }

    public function test_an_admin_can_open_admin_pages(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/users')->assertOk()->assertSee('Add a panel user');
        $this->actingAs($admin)->get('/activity')->assertOk()->assertSee('Recent changes');
    }

    public function test_an_admin_can_open_the_admin_security_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/security')->assertOk()->assertSee('Two factor login');
    }

    public function test_an_admin_can_open_the_server_tools(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/services')->assertOk()->assertSee('System services');
        $this->actingAs($admin)->get('/admin/backups')->assertOk()->assertSee('Create a backup');
        $this->actingAs($admin)->get('/admin/cron')->assertOk()->assertSee('Cron jobs');
    }

    public function test_an_operator_cannot_open_the_server_tools(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/admin/services')->assertForbidden();
        $this->actingAs($operator)->get('/admin/backups')->assertForbidden();
        $this->actingAs($operator)->get('/admin/cron')->assertForbidden();
    }

    public function test_an_operator_cannot_open_the_admin_security_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/admin/security')->assertForbidden();
    }

    public function test_an_admin_can_open_the_dns_zones_page(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/dns')->assertOk()->assertSee('Add a DNS zone');
    }

    public function test_an_operator_cannot_open_the_dns_zones_page(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        $this->actingAs($operator)->get('/admin/dns')->assertForbidden();
    }

    public function test_a_new_zone_is_written_to_bind(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->mock(PanelHelper::class, function ($mock) {
            $mock->shouldReceive('runInput')->once()->withArgs(function (string $zone, string $action, string $domain) {
                return $action === 'dns:zone:sync'
                    && $domain === 'example.com'
                    && str_contains($zone, 'IN SOA ns1.example.com.')
                    && str_contains($zone, 'IN NS ns2.example.com.')
                    && str_contains($zone, 'www 3600 IN A 127.0.0.1');
            });
        });

        $this->actingAs($admin)->post('/admin/dns', ['domain' => 'example.com'])
            ->assertRedirect(route('admin.dns.index'));

        $this->assertDatabaseHas('dns_zones', ['domain' => 'example.com']);
        $this->assertDatabaseHas('dns_records', ['name' => 'www', 'type' => 'A']);
    }

    public function test_a_dns_record_needs_a_value_that_matches_its_type(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $zone = DnsZone::create(['domain' => 'example.com', 'ip' => '127.0.0.1']);

        $this->actingAs($admin)
            ->post('/admin/dns/'.$zone->id.'/records', [
                'name' => 'mail',
                'type' => 'A',
                'content' => 'not an address',
            ])
            ->assertSessionHasErrors('content');
    }

    public function test_the_operator_pages_render(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/backups')->assertOk()->assertSee('Create a backup');
        $this->actingAs($admin)->get('/cron')->assertOk()->assertSee('Add a cron job');
        $this->actingAs($admin)->get('/security')->assertOk()->assertSee('Two factor login');
    }

    public function test_login_asks_for_a_code_when_two_factor_is_on(): void
    {
        $user = User::factory()->create([
            'password' => 'secret-password',
            'two_factor_secret' => Totp::generateSecret(),
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ])->assertRedirect(route('two-factor.show'));

        $this->assertGuest();

        $this->post('/two-factor', ['code' => Totp::code($user->fresh()->two_factor_secret)])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_a_wrong_two_factor_code_is_rejected(): void
    {
        $user = User::factory()->create([
            'password' => 'secret-password',
            'two_factor_secret' => 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ',
            'two_factor_confirmed_at' => now(),
        ]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'secret-password',
        ]);

        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    public function test_an_admin_can_add_a_user(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->post('/users', [
            'name' => 'Operator',
            'email' => 'operator@example.com',
            'password' => 'operator-password1',
            'role' => 'operator',
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'operator@example.com',
            'role' => 'operator',
        ]);
    }

    public function test_a_cron_job_needs_five_schedule_fields(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)
            ->from('/cron')
            ->post('/cron', ['schedule' => 'every day', 'command' => 'true'])
            ->assertSessionHasErrors('schedule');
    }
}
