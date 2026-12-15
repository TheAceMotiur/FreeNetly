<?php

namespace Tests\Feature;

use App\Http\Middleware\TrustPanelProxy;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_page_carries_the_browser_guards(): void
    {
        $user = User::factory()->create(['role' => 'operator']);

        $response = $this->actingAs($user)->get('/');

        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'same-origin');
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_a_listed_proxy_gives_the_real_visitor_address(): void
    {
        config(['panel.trusted_proxies' => '*']);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.5',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.9',
        ]);
        $request->setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

        (new TrustPanelProxy)->handle($request, fn () => response('ok'));

        $this->assertSame('198.51.100.9', $request->ip());
    }

    public function test_an_unlisted_proxy_keeps_the_direct_address(): void
    {
        config(['panel.trusted_proxies' => '']);

        $request = Request::create('/', 'GET', [], [], [], [
            'REMOTE_ADDR' => '203.0.113.5',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.9',
        ]);
        $request->setTrustedProxies([], Request::HEADER_X_FORWARDED_FOR);

        (new TrustPanelProxy)->handle($request, fn () => response('ok'));

        $this->assertSame('203.0.113.5', $request->ip());
    }
}
