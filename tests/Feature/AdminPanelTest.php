<?php

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\Website;
use App\Services\StackManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();
});

it('keeps an account out of the administration pages', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('admin.users.index'))
        ->assertForbidden();
});

it('lets an administrator open the account list', function () {
    User::factory()->count(2)->create();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Users')
            ->has('users', 3)
            ->where('summary.users', 3)
            ->where('summary.admins', 1));
});

it('shows only its own websites to an account and every website to an admin', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();

    Website::factory()->create(['domain' => 'mine.example.com', 'user_id' => $owner->id]);
    Website::factory()->create(['domain' => 'theirs.example.com', 'user_id' => $other->id]);

    $this->actingAs($owner)
        ->get(route('websites.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('websites', 1)
            ->where('websites.0.domain', 'mine.example.com'));

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('websites.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('websites', 2));
});

it('blocks an account from opening or deleting another account website', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $website = Website::factory()->create(['user_id' => $other->id]);

    $this->actingAs($owner)->get(route('websites.show', $website))->assertForbidden();
    $this->actingAs($owner)->delete(route('websites.destroy', $website))->assertForbidden();

    expect($website->fresh())->not->toBeNull();
});

it('creates an account with its own limits', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'name' => 'New Client',
            'email' => 'client@example.com',
            'password' => 'client-pass-1',
            'role' => 'user',
            'limits' => ['websites' => 2, 'databases' => 1],
        ])
        ->assertRedirect(route('admin.users.index'));

    $created = User::query()->where('email', 'client@example.com')->sole();

    expect($created->role)->toBe(UserRole::User)
        ->and($created->max_websites)->toBe(2)
        ->and($created->name)->toBe('New Client')
        ->and(ActivityLog::query()->where('action', 'user.created')->count())->toBe(1);
});

it('stops the last administrator from losing admin rights', function () {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->put(route('admin.users.update', $admin), [
            'name' => $admin->name,
            'email' => $admin->email,
            'role' => 'user',
        ])
        ->assertSessionHas('error');

    expect($admin->fresh()->role)->toBe(UserRole::Admin);
});

it('suspends and reactivates an account', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->create();

    $this->actingAs($admin)->put(route('admin.users.update', $client), [
        'name' => $client->name,
        'email' => $client->email,
        'role' => 'user',
        'suspended' => true,
    ])->assertRedirect(route('admin.users.index'));

    expect($client->fresh()->isSuspended())->toBeTrue();

    $this->actingAs($admin)->put(route('admin.users.update', $client), [
        'name' => $client->name,
        'email' => $client->email,
        'role' => 'user',
        'suspended' => false,
    ]);

    expect($client->fresh()->isSuspended())->toBeFalse();
});

it('enforces the website limit of an account', function () {
    $account = User::factory()->create(['max_websites' => 1]);
    Website::factory()->create(['user_id' => $account->id]);

    $this->actingAs($account)
        ->post(route('websites.store'), [
            'domain' => 'second.example.com',
            'document_root' => '/var/www/second.example.com/public_html',
            'php_version' => '8.4',
            'port' => 80,
            'status' => 'active',
        ])
        ->assertSessionHasErrors('domain');

    expect(Website::query()->count())->toBe(1);
});

it('does not delete an account that still owns items', function () {
    $admin = User::factory()->admin()->create();
    $client = User::factory()->create();
    Website::factory()->create(['user_id' => $client->id]);

    $this->actingAs($admin)
        ->delete(route('admin.users.destroy', $client))
        ->assertSessionHas('error');

    expect($client->fresh())->not->toBeNull();
});

it('shows the audit trail to an administrator', function () {
    ActivityLog::record('user.created', 'A test entry.', null, [], 'admin@example.com');
    $this->travel(1)->minutes();

    $this->actingAs(User::factory()->admin()->create())
        ->get(route('admin.activity'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('admin/Activity')
            ->where('entries', fn ($entries): bool => collect($entries)->contains(
                fn (array $entry): bool => $entry['action'] === 'user.created'
                    && $entry['actor'] === 'admin@example.com',
            )));
});
