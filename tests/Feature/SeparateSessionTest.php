<?php

namespace Tests\Feature;

use App\Models\HostingPackage;
use App\Models\User;
use Illuminate\Auth\SessionGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeparateSessionTest extends TestCase
{
    use RefreshDatabase;

    private function account(string $domain = 'client.test'): User
    {
        return User::factory()->create([
            'role' => 'operator',
            'domain' => $domain,
            'package_id' => HostingPackage::default()->id,
        ]);
    }

    public function test_the_user_port_and_the_admin_port_use_different_session_cookies(): void
    {
        $base = (string) config('session.cookie');

        $user = $this->get('https://localhost:2083/login')->assertOk();
        $this->assertNotNull($user->getCookie($base, false));
        $this->assertNull($user->getCookie($base.'-admin', false));

        $admin = $this->get('https://localhost:2087/login')->assertOk();
        $this->assertNotNull($admin->getCookie($base.'-admin', false));
        $this->assertNull($admin->getCookie($base, false));
    }

    public function test_the_remember_cookie_has_its_own_name_on_the_admin_port(): void
    {
        config(['panel.admin_session' => false]);
        $this->assertSame('remember_web_'.sha1(SessionGuard::class), auth()->guard('web')->getRecallerName());

        config(['panel.admin_session' => true]);
        $this->assertSame('remember_web_admin_'.sha1(SessionGuard::class), auth()->guard('web')->getRecallerName());
    }

    public function test_a_hosting_account_cannot_sign_in_on_the_admin_port(): void
    {
        config(['panel.enforce_ports' => true, 'panel.port' => 2083, 'panel.admin_port' => 2087]);
        $user = User::factory()->create([
            'role' => 'operator',
            'username' => 'client',
            'password' => 'Password12345',
        ]);

        $this->post('https://localhost:2087/login', [
            'email' => 'client',
            'password' => 'Password12345',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_an_admin_starts_an_impersonation_on_the_user_port_and_leaves_it(): void
    {
        config(['panel.enforce_ports' => true, 'panel.port' => 2083, 'panel.admin_port' => 2087]);
        $admin = User::factory()->create(['role' => 'admin']);
        $target = $this->account('client.test');

        $response = $this->actingAs($admin)
            ->post('https://localhost:2087/accounts/'.$target->id.'/impersonate');

        $location = (string) $response->headers->get('Location');
        $this->assertStringStartsWith('https://localhost:2083/impersonate/handoff?token=', $location);

        $handoff = $this->get($location);
        $handoff->assertRedirect();
        $this->assertAuthenticatedAs($target);
        $this->assertSame($admin->id, session('impersonate_id'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.impersonate']);

        $leave = $this->post('https://localhost:2083/impersonate/leave');
        $leave->assertRedirect('https://localhost:2087/accounts');
        $this->assertGuest();
        $this->assertNull(session('impersonate_id'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'account.impersonate.leave']);
    }

    public function test_an_impersonation_token_works_only_one_time(): void
    {
        config(['panel.enforce_ports' => true, 'panel.port' => 2083, 'panel.admin_port' => 2087]);
        $admin = User::factory()->create(['role' => 'admin']);
        $target = $this->account('client.test');

        $response = $this->actingAs($admin)
            ->post('https://localhost:2087/accounts/'.$target->id.'/impersonate');

        $location = (string) $response->headers->get('Location');
        $this->get($location)->assertRedirect();

        $this->get($location)->assertRedirect(route('login'));
        $this->assertAuthenticatedAs($target);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'account.impersonate.leave']);
    }
}
