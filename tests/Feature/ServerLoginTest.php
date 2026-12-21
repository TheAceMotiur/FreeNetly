<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\PanelHelper;
use App\Services\SystemAuth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Mockery;
use Tests\TestCase;

class ServerLoginTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @param  array{username: string, name: string, admin: bool}|null  $result
     */
    private function fakeServerAuth(?array $result): void
    {
        $auth = Mockery::mock(SystemAuth::class);

        if ($result === null) {
            $auth->shouldReceive('verify')->once()->andReturnNull();
        } else {
            $auth->shouldReceive('verify')->once()->andReturn($result);
        }

        $this->app->instance(SystemAuth::class, $auth);
    }

    public function test_the_login_page_asks_for_a_server_username_or_email(): void
    {
        $this->get('/login')
            ->assertOk()
            ->assertSee('Username or email')
            ->assertSee('server password');
    }

    public function test_a_server_user_can_log_in_with_the_server_password(): void
    {
        $this->fakeServerAuth([
            'username' => 'root',
            'name' => 'Root User',
            'admin' => true,
        ]);

        $this->post('/login', [
            'email' => 'root',
            'password' => 'server-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();

        $user = User::where('system_username', 'root')->firstOrFail();

        $this->assertSame('Root User', $user->name);
        $this->assertSame('admin', $user->role);
        $this->assertTrue($user->isSystemUser());
        $this->assertSame('root', $user->loginName());
        $this->assertFalse($user->must_change_password);
    }

    public function test_a_server_user_login_updates_the_panel_record(): void
    {
        $user = User::factory()->create([
            'email' => 'root@freenetly.local',
            'system_username' => 'root',
            'role' => 'operator',
        ]);

        $this->fakeServerAuth([
            'username' => 'root',
            'name' => 'Root User',
            'admin' => true,
        ]);

        $this->post('/login', [
            'email' => 'root',
            'password' => 'server-password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user->fresh());
        $this->assertSame('root', $user->fresh()->system_username);
        $this->assertSame('admin', $user->fresh()->role);
    }

    public function test_a_wrong_server_password_is_rejected(): void
    {
        $this->fakeServerAuth(null);

        $this->from('/login')->post('/login', [
            'email' => 'root',
            'password' => 'wrong-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_a_server_user_without_admin_rights_is_rejected(): void
    {
        $this->fakeServerAuth([
            'username' => 'bob',
            'name' => 'Bob',
            'admin' => false,
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'bob',
            'password' => 'server-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['system_username' => 'bob']);
    }

    public function test_a_suspended_server_user_cannot_log_in(): void
    {
        User::factory()->create([
            'system_username' => 'root',
            'role' => 'admin',
            'suspended_at' => now(),
        ]);

        $this->fakeServerAuth([
            'username' => 'root',
            'name' => 'Root',
            'admin' => true,
        ]);

        $this->from('/login')->post('/login', [
            'email' => 'root',
            'password' => 'server-password',
        ])->assertRedirect('/login')->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_a_server_user_cannot_change_the_panel_password(): void
    {
        $user = User::factory()->create([
            'system_username' => 'root',
            'role' => 'admin',
            'password' => 'OldSecret12345',
        ]);

        $this->actingAs($user)
            ->get(route('password.change'))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');

        $this->actingAs($user)
            ->post(route('password.change.store'), [
                'current_password' => 'OldSecret12345',
                'password' => 'NewSecret12345',
                'password_confirmation' => 'NewSecret12345',
            ])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas('error');
    }

    public function test_a_server_user_cannot_reset_the_panel_password_by_email(): void
    {
        Notification::fake();

        $user = User::factory()->create([
            'system_username' => 'root',
            'role' => 'admin',
        ]);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $user->email])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', 'If an account uses this address, a reset link is sent. Check the mailbox.');

        Notification::assertNothingSent();
    }

    public function test_the_password_reset_page_gives_the_same_answer_for_an_unknown_address(): void
    {
        Notification::fake();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => 'nobody@example.com'])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', 'If an account uses this address, a reset link is sent. Check the mailbox.')
            ->assertSessionHasNoErrors();

        Notification::assertNothingSent();
    }

    public function test_the_account_page_explains_the_server_login(): void
    {
        $user = User::factory()->create([
            'system_username' => 'root',
            'role' => 'admin',
        ]);

        $this->actingAs($user)
            ->get(route('account.show'))
            ->assertOk()
            ->assertSee('Server login')
            ->assertSee('root')
            ->assertDontSee('Change the password');
    }

    public function test_the_system_auth_service_parses_the_helper_output(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')
            ->once()
            ->with('server-secret', 'auth:verify', 'ubuntu')
            ->andReturn("uid=1000\nname=Ubuntu User\ngroups=ubuntu,sudo\n");

        $result = (new SystemAuth($helper))->verify('ubuntu', 'server-secret');

        $this->assertSame([
            'username' => 'ubuntu',
            'name' => 'Ubuntu User',
            'admin' => true,
        ], $result);
    }

    public function test_the_system_auth_service_marks_a_normal_user_as_not_admin(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldReceive('runInput')
            ->once()
            ->with('server-secret', 'auth:verify', 'bob')
            ->andReturn("uid=1001\nname=Bob\ngroups=users\n");

        $result = (new SystemAuth($helper))->verify('bob', 'server-secret');

        $this->assertSame([
            'username' => 'bob',
            'name' => 'Bob',
            'admin' => false,
        ], $result);
    }

    public function test_the_system_auth_service_refuses_a_bad_username(): void
    {
        $helper = Mockery::mock(PanelHelper::class);
        $helper->shouldNotReceive('runInput');

        $this->assertNull((new SystemAuth($helper))->verify('bad name', 'server-secret'));
    }
}
