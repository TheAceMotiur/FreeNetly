<?php

use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

it('sends a guest to the login page', function () {
    $this->get(route('dashboard'))->assertRedirect(route('login'));
});

it('sends a signed-in account to the installer before the stack exists', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->get(route('dashboard'))
        ->assertRedirect(route('installer.index'));
});

it('locks write requests until the stack is installed', function () {
    $this->actingAs(User::factory()->admin()->create())
        ->post(route('websites.store'), [])
        ->assertRedirect(route('installer.index'));
});

it('renders the one-click hybrid installer', function () {
    $this->get(route('installer.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('installer/Index')
            ->where('stack.value', 'hybrid')
            ->has('stack.components', 8)
            ->where('current.installed', false));
});
