<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\User;
use App\Services\ManagedDatabases;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PanelUrlTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_public_url_sets_every_panel_link(): void
    {
        config(['panel.public_url' => 'https://panel.example.com/']);

        $this->get('/login')
            ->assertOk()
            ->assertSee('action="https://panel.example.com/login"', false)
            ->assertSee('https://panel.example.com/forgot-password', false);
    }

    public function test_without_a_public_url_the_request_address_is_used(): void
    {
        config(['panel.public_url' => '']);

        $this->get('http://client.test/login')
            ->assertOk()
            ->assertSee('action="http://client.test/login"', false);
    }

    public function test_a_database_error_shows_a_short_message_and_keeps_the_details(): void
    {
        $this->app->instance(ManagedDatabases::class, new class extends ManagedDatabases
        {
            public function create(string $name): string
            {
                throw new \PDOException('SQLSTATE[HY000] [2002] Connection refused');
            }
        });

        $operator = User::factory()->create([
            'role' => 'operator',
            'domain' => 'example.com',
            'package_id' => HostingPackage::default()->id,
        ]);

        $this->actingAs($operator)
            ->from('/databases')
            ->post('/databases', ['name' => 'example_db'])
            ->assertRedirect('/databases')
            ->assertSessionHas('error', 'The database could not be created. Check that MariaDB runs, then try again.');
    }
}
