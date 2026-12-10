<?php

use App\Models\ApiToken;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use App\Services\StackManager;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    app(StackManager::class)->install();
});

it('gives a reseller only its own clients', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);
    $client = User::factory()->create(['parent_id' => $reseller->id]);
    $otherReseller = User::factory()->create(['role' => 'reseller']);
    User::factory()->create(['parent_id' => $otherReseller->id]);

    $this->actingAs($reseller)
        ->get('/reseller/clients')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('reseller/Clients')
            ->has('clients', 1)
            ->where('clients.0.id', $client->id)
            ->where('quota.quota', 3));

    $this->actingAs($reseller)->get('/admin/users')->assertForbidden();
    $this->actingAs($client)->get('/reseller/clients')->assertForbidden();
});

it('lets a reseller create a client under itself', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);
    $plan = Plan::factory()->create(['name' => 'Small', 'max_websites' => 2, 'max_databases' => 2, 'max_mailboxes' => 5, 'max_ftp_accounts' => 2, 'max_disk_mb' => 2048]);

    $this->actingAs($reseller)
        ->post('/reseller/clients', [
            'name' => 'New Client',
            'email' => 'client@example.com',
            'password' => 'Client-pass-1',
            'plan_id' => $plan->id,
        ])
        ->assertRedirect('/reseller/clients');

    $client = User::query()->where('email', 'client@example.com')->sole();

    expect($client->parent_id)->toBe($reseller->id)
        ->and($client->role->value)->toBe('user')
        ->and($client->username)->not->toBeNull()
        ->and($client->plan_id)->toBe($plan->id);
});

it('stops a reseller at its client quota', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 1]);
    User::factory()->create(['parent_id' => $reseller->id]);

    $this->actingAs($reseller)
        ->post('/reseller/clients', [
            'name' => 'Second',
            'email' => 'second@example.com',
            'password' => 'Second-pass-1',
        ])
        ->assertSessionHasErrors('account');

    expect(User::query()->where('email', 'second@example.com')->exists())->toBeFalse();
});

it('does not let a reseller give a client a bigger plan', function () {
    $small = Plan::factory()->create(['name' => 'Small', 'max_websites' => 2, 'max_databases' => 2, 'max_mailboxes' => 5, 'max_ftp_accounts' => 2, 'max_disk_mb' => 2048]);
    $big = Plan::factory()->create(['name' => 'Big', 'max_websites' => 90, 'max_databases' => 90, 'max_mailboxes' => 90, 'max_ftp_accounts' => 90, 'max_disk_mb' => 90000]);
    $reseller = User::factory()->create(['role' => 'reseller', 'plan_id' => $small->id, 'max_accounts' => 3]);

    $this->actingAs($reseller)
        ->post('/reseller/clients', [
            'name' => 'Too Big',
            'email' => 'big@example.com',
            'password' => 'Big-pass-123',
            'plan_id' => $big->id,
        ])
        ->assertSessionHasErrors('plan_id');
});

it('shows a reseller the sites of its clients only', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);
    $client = User::factory()->create(['parent_id' => $reseller->id]);
    Website::factory()->create(['domain' => 'client.example.com', 'user_id' => $client->id]);
    Website::factory()->create(['domain' => 'foreign.example.com', 'user_id' => User::factory()->create()->id]);

    $this->actingAs($reseller)
        ->get(route('websites.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->has('websites', 1)
            ->where('websites.0.domain', 'client.example.com'));
});

it('creates a token on the panel page', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);

    $this->actingAs($reseller)
        ->get('/api-tokens')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('api-tokens/Index')
            ->where('canUseWhm', true));

    $this->actingAs($reseller)
        ->post('/api-tokens', ['name' => 'WHMCS', 'abilities' => ['whm', 'accounts:read'], 'days' => 30])
        ->assertSessionHas('new_token');

    expect(ApiToken::query()->count())->toBe(1);
});

it('keeps a client token away from the whm ability', function () {
    $client = User::factory()->create();

    $this->actingAs($client)
        ->post('/api-tokens', ['name' => 'WHMCS', 'abilities' => ['whm']])
        ->assertSessionHasErrors('abilities.0');
});

it('requires a token and the right ability on the rest api', function () {
    $reseller = User::factory()->create(['role' => 'reseller']);

    $this->getJson('/api/v1/accounts')->assertUnauthorized();

    $read = ApiToken::issue($reseller, 'read', [ApiToken::READ_ACCOUNTS])['plain'];

    $this->withHeader('Authorization', 'Bearer '.$read)
        ->getJson('/api/v1/accounts')
        ->assertOk()
        ->assertJsonCount(0, 'data');

    $this->withHeader('Authorization', 'Bearer '.$read)
        ->postJson('/api/v1/accounts', [])
        ->assertForbidden();
});

it('creates, suspends, unsuspends and terminates a client over the rest api', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);
    $token = ApiToken::issue($reseller, 'api', [ApiToken::READ_ACCOUNTS, ApiToken::WRITE_ACCOUNTS])['plain'];

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/accounts', [
            'name' => 'Api Client',
            'username' => 'apiclient',
            'email' => 'api-client@example.com',
            'password' => 'Api-client-pass-1',
            'domain' => 'api-client.example.com',
        ])
        ->assertCreated()
        ->assertJsonPath('data.username', 'apiclient')
        ->assertJsonPath('data.domains.0', 'api-client.example.com');

    $client = User::query()->where('username', 'apiclient')->sole();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/accounts/'.$client->id.'/suspend')
        ->assertOk();

    expect($client->fresh()->isSuspended())->toBeTrue();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/accounts/'.$client->id.'/unsuspend')
        ->assertOk();

    expect($client->fresh()->isSuspended())->toBeFalse();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->postJson('/api/v1/accounts/'.$client->id.'/password', ['password' => 'Changed-pass-123'])
        ->assertOk();

    $this->withHeader('Authorization', 'Bearer '.$token)
        ->deleteJson('/api/v1/accounts/'.$client->id)
        ->assertNoContent();

    expect(User::query()->find($client->id))->toBeNull();
});

it('answers the whm calls a whmcs server needs', function () {
    $admin = User::factory()->admin()->create();
    $plan = Plan::factory()->create(['name' => 'Starter']);
    $token = ApiToken::issue($admin, 'WHMCS', [ApiToken::WHM])['plain'];
    $headers = ['Authorization' => 'WHM root:'.$token];

    $this->withHeaders($headers)
        ->getJson('/json-api/createacct?'.http_build_query([
            'username' => 'acctone',
            'domain' => 'acctone.example.com',
            'plan' => $plan->name,
            'password' => 'Acct-pass-123',
            'contactemail' => 'acctone@example.com',
        ]))
        ->assertOk()
        ->assertJsonPath('metadata.result', 1);

    $account = User::query()->where('username', 'acctone')->sole();

    expect($account->email)->toBe('acctone@example.com')
        ->and($account->websites()->value('domain'))->toBe('acctone.example.com');

    $this->withHeaders($headers)
        ->getJson('/json-api/listaccts')
        ->assertOk()
        ->assertJsonPath('metadata.result', 1)
        ->assertJsonCount(1, 'data.acct')
        ->assertJsonPath('data.acct.0.user', 'acctone');

    $this->withHeaders($headers)
        ->getJson('/json-api/suspendacct?user=acctone')
        ->assertJsonPath('metadata.result', 1);

    expect($account->fresh()->isSuspended())->toBeTrue();

    $this->withHeaders($headers)
        ->getJson('/json-api/removeacct?username=acctone')
        ->assertJsonPath('metadata.result', 1);

    expect(User::query()->find($account->id))->toBeNull();
});

it('scopes the whm calls to the reseller clients', function () {
    $reseller = User::factory()->create(['role' => 'reseller', 'max_accounts' => 3]);
    $own = User::factory()->create(['parent_id' => $reseller->id]);
    Website::factory()->create(['domain' => 'own.example.com', 'user_id' => $own->id]);
    $token = ApiToken::issue($reseller, 'WHM', [ApiToken::WHM])['plain'];

    $this->withHeaders(['Authorization' => 'WHM reseller:'.$token])
        ->getJson('/json-api/listaccts')
        ->assertOk()
        ->assertJsonCount(1, 'data.acct')
        ->assertJsonPath('data.acct.0.user', $own->username)
        ->assertJsonPath('data.acct.0.owner', $reseller->username);

    $this->withHeaders(['Authorization' => 'WHM reseller:'.$token])
        ->getJson('/json-api/accountsummary?user=someone-else')
        ->assertJsonPath('metadata.result', 0);
});

it('rejects a token without the whm ability', function () {
    $admin = User::factory()->admin()->create();
    $read = ApiToken::issue($admin, 'read', [ApiToken::READ_ACCOUNTS])['plain'];

    $this->withHeaders(['Authorization' => 'WHM root:'.$read])
        ->getJson('/json-api/listaccts')
        ->assertForbidden()
        ->assertJsonPath('metadata.result', 0);
});

it('signs a client in with a username', function () {
    $user = User::factory()->create(['username' => 'maya01']);

    $this->post('/login', ['email' => 'maya01', 'password' => 'password'])
        ->assertRedirect('/');

    $this->assertAuthenticatedAs($user);
});
