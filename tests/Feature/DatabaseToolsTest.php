<?php

namespace Tests\Feature;

use App\Models\DatabaseRemoteHost;
use App\Models\ManagedDatabase;
use App\Models\User;
use App\Services\ManagedDatabases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

class DatabaseToolsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_user_database_group_lists_the_four_tools(): void
    {
        $index = (string) tempnam(sys_get_temp_dir(), 'pma');
        config(['panel.phpmyadmin_index' => $index]);

        try {
            $response = $this->actingAs(User::factory()->create())
                ->get('/')
                ->assertOk()
                ->assertSee('Database Wizard')
                ->assertSee('Remote Database');

            $response->assertSeeInOrder([
                url('/phpmyadmin-signon'),
                route('databases.index'),
                route('databases.wizard'),
                route('databases.remote'),
            ], false);
        } finally {
            @unlink($index);
        }
    }

    public function test_the_whm_database_group_lists_the_four_tools(): void
    {
        $index = (string) tempnam(sys_get_temp_dir(), 'pma');
        config(['panel.phpmyadmin_index' => $index]);

        try {
            $response = $this->actingAs(User::factory()->create(['role' => 'admin']))
                ->get('/admin')
                ->assertOk()
                ->assertSee('Database Wizard')
                ->assertSee('Remote Database');

            $response->assertSeeInOrder([
                url('/phpmyadmin-signon'),
                route('admin.databases.index'),
                route('admin.databases.wizard'),
                route('admin.databases.remote'),
            ], false);
        } finally {
            @unlink($index);
        }
    }

    public function test_the_database_wizard_page_renders(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('databases.wizard'))
            ->assertOk()
            ->assertSee('Create a database and its user');
    }

    public function test_the_database_wizard_creates_a_database_and_user(): void
    {
        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('create')->once()->with('shop_db')->andReturn('Pass1234Word5678Abcd');
        $manager->shouldReceive('username')->once()->with('shop_db')->andReturn('shop_db_u');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs(User::factory()->create())
            ->post(route('databases.wizard.store'), ['name' => 'shop_db'])
            ->assertRedirect(route('databases.index'))
            ->assertSessionHas('credentials');

        $this->assertDatabaseHas('managed_databases', ['name' => 'shop_db', 'username' => 'shop_db_u']);
        $this->assertSame('Pass1234Word5678Abcd', session('credentials')['password']);
    }

    public function test_the_remote_database_page_renders(): void
    {
        $user = User::factory()->create();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);
        DatabaseRemoteHost::create(['managed_database_id' => $database->id, 'host' => '203.0.113.25']);

        $this->actingAs($user)
            ->get(route('databases.remote'))
            ->assertOk()
            ->assertSee('Allow a remote host')
            ->assertSee('203.0.113.25')
            ->assertSee('shop_u');
    }

    public function test_a_user_can_allow_a_remote_host(): void
    {
        $user = User::factory()->create();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('isValidRemoteHost')->once()->with('203.0.113.25')->andReturnTrue();
        $manager->shouldReceive('addRemoteHost')->once()->with('shop', '203.0.113.25')->andReturn('RemotePass1234567890Abcd');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($user)
            ->post(route('databases.remote.store'), ['database_id' => $database->id, 'host' => '203.0.113.25'])
            ->assertRedirect(route('databases.remote'))
            ->assertSessionHas('remote_credentials');

        $this->assertDatabaseHas('database_remote_hosts', [
            'managed_database_id' => $database->id,
            'host' => '203.0.113.25',
        ]);
        $this->assertSame('RemotePass1234567890Abcd', session('remote_credentials')['password']);
    }

    public function test_a_user_can_remove_a_remote_host(): void
    {
        $user = User::factory()->create();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $user->id]);
        $remote = DatabaseRemoteHost::create(['managed_database_id' => $database->id, 'host' => '203.0.113.25']);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('dropRemoteHost')->once()->with('shop', '203.0.113.25');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($user)
            ->delete(route('databases.remote.destroy', $remote))
            ->assertRedirect(route('databases.remote'));

        $this->assertDatabaseMissing('database_remote_hosts', ['id' => $remote->id]);
    }

    public function test_another_user_cannot_change_a_remote_host(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $owner->id]);
        $remote = DatabaseRemoteHost::create(['managed_database_id' => $database->id, 'host' => '203.0.113.25']);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldNotReceive('dropRemoteHost');
        $manager->shouldNotReceive('addRemoteHost');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($other)
            ->post(route('databases.remote.store'), ['database_id' => $database->id, 'host' => '203.0.113.30'])
            ->assertSessionHas('error');

        $this->actingAs($other)
            ->delete(route('databases.remote.destroy', $remote))
            ->assertForbidden();
    }

    public function test_the_private_remote_hosts_are_rejected(): void
    {
        $manager = new ManagedDatabases;

        $this->assertTrue($manager->isValidRemoteHost('203.0.113.25'));
        $this->assertTrue($manager->isValidRemoteHost('%'));
        $this->assertFalse($manager->isValidRemoteHost('localhost'));
        $this->assertFalse($manager->isValidRemoteHost('127.0.0.1'));
        $this->assertFalse($manager->isValidRemoteHost('bad host;drop'));
    }

    public function test_an_admin_can_manage_all_databases_from_whm(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['domain' => 'example.com']);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $owner->id]);

        $this->actingAs($admin)
            ->get(route('admin.databases.index'))
            ->assertOk()
            ->assertSee('shop')
            ->assertSee($owner->loginName());

        $this->actingAs($admin)
            ->get(route('admin.databases.wizard'))
            ->assertOk()
            ->assertSee('Create a database and its user');

        $this->actingAs($admin)
            ->get(route('admin.databases.remote'))
            ->assertOk()
            ->assertSee('shop (shop_u)');
    }

    public function test_an_admin_can_allow_a_remote_host_for_an_account_database(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $owner = User::factory()->create(['domain' => 'example.com']);
        $database = ManagedDatabase::create(['name' => 'shop', 'username' => 'shop_u', 'user_id' => $owner->id]);

        $manager = Mockery::mock(ManagedDatabases::class);
        $manager->shouldReceive('isValidRemoteHost')->once()->with('203.0.113.25')->andReturnTrue();
        $manager->shouldReceive('addRemoteHost')->once()->with('shop', '203.0.113.25')->andReturn('RemotePass1234567890Abcd');
        $this->app->instance(ManagedDatabases::class, $manager);

        $this->actingAs($admin)
            ->post(route('admin.databases.remote.store'), ['database_id' => $database->id, 'host' => '203.0.113.25'])
            ->assertRedirect(route('admin.databases.remote'));

        $this->assertDatabaseHas('database_remote_hosts', [
            'managed_database_id' => $database->id,
            'host' => '203.0.113.25',
        ]);
    }

    public function test_an_operator_cannot_open_the_whm_database_pages(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);

        foreach ([
            route('admin.databases.index'),
            route('admin.databases.wizard'),
            route('admin.databases.remote'),
        ] as $url) {
            $this->actingAs($operator)->get($url)->assertForbidden();
        }
    }
}
