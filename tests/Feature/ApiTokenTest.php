<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Mailbox;
use App\Models\User;
use App\Models\Website;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenTest extends TestCase
{
    use RefreshDatabase;

    private function tokenFor(User $user): string
    {
        [, $plain] = ApiToken::issue($user, 'test');

        return $plain;
    }

    public function test_the_api_needs_a_token(): void
    {
        $this->getJson('/api/v1/sites')->assertUnauthorized();
        $this->withHeader('Authorization', 'Bearer fn_wrong')->getJson('/api/v1/sites')->assertUnauthorized();
    }

    public function test_a_token_lists_only_the_own_sites(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $other = User::factory()->create(['role' => 'operator']);

        Website::create(['domain' => 'mine.example', 'document_root' => '/var/www/mine.example/public_html', 'user_id' => $user->id]);
        Website::create(['domain' => 'other.example', 'document_root' => '/var/www/other.example/public_html', 'user_id' => $other->id]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->getJson('/api/v1/sites')
            ->assertOk()
            ->assertJsonFragment(['domain' => 'mine.example'])
            ->assertJsonMissing(['domain' => 'other.example']);
    }

    public function test_a_token_lists_the_mailboxes_of_the_owner(): void
    {
        $user = User::factory()->create(['role' => 'operator']);
        $site = Website::create(['domain' => 'example.com', 'document_root' => '/var/www/example.com/public_html', 'user_id' => $user->id]);

        Mailbox::create([
            'website_id' => $site->id,
            'user_id' => $user->id,
            'email' => 'info@example.com',
            'password' => '$6$test',
            'quota_mb' => 512,
        ]);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($user))
            ->getJson('/api/v1/mailboxes')
            ->assertOk()
            ->assertJsonFragment(['email' => 'info@example.com']);
    }

    public function test_only_an_admin_can_read_the_dns_zones(): void
    {
        $operator = User::factory()->create(['role' => 'operator']);
        $admin = User::factory()->create(['role' => 'admin']);

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($operator))
            ->getJson('/api/v1/dns-zones')->assertForbidden();

        $this->withHeader('Authorization', 'Bearer '.$this->tokenFor($admin))
            ->getJson('/api/v1/dns-zones')->assertOk();
    }

    public function test_an_admin_can_create_a_token_and_sees_it_once(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $this->actingAs($admin)->get('/admin/api')->assertOk()->assertSee('Create a token');

        $this->actingAs($admin)
            ->post('/admin/api', ['name' => 'billing'])
            ->assertRedirect(route('admin.api.index'))
            ->assertSessionHas('plain_token');

        $this->assertDatabaseHas('api_tokens', ['name' => 'billing', 'user_id' => $admin->id]);
    }

    public function test_an_operator_cannot_open_the_token_page(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'operator']))
            ->get('/admin/api')
            ->assertForbidden();
    }
}
