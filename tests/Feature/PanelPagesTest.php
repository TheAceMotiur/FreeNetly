<?php

namespace Tests\Feature;

use App\Models\User;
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
            ->assertSee('Manage websites')
            ->assertSee('Services');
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

    public function test_an_admin_can_open_the_admin_panel(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'admin']))
            ->get('/admin')
            ->assertOk()
            ->assertSee('Server information')
            ->assertSee('Hosting packages');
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
