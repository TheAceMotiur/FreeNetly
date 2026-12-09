<?php

use App\Models\User;
use App\Services\StackManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();
});

it('renders the sign-in page', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/Login'));
});

it('renders the account page for a signed-in user', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('account.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('account/Index')
            ->where('limits.websites.limit', 10));
});

it('sends a guest to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('signs an account in and records the login time', function () {
    $user = User::factory()->create(['password' => 'secret-pass']);

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'secret-pass',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($user);
    expect($user->fresh()->last_login_at)->not->toBeNull();
});

it('rejects a wrong password', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'wrong-password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('refuses a suspended account', function () {
    $user = User::factory()->suspended()->create();

    $this->post(route('login.store'), [
        'email' => $user->email,
        'password' => 'password',
    ])->assertSessionHasErrors('email');

    $this->assertGuest();
});

it('signs a suspended account out on its next request', function () {
    $user = User::factory()->suspended()->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(route('login'));

    $this->assertGuest();
});

it('signs an account out', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});
