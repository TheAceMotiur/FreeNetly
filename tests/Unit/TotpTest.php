<?php

namespace Tests\Unit;

use App\Services\Totp;
use PHPUnit\Framework\TestCase;

class TotpTest extends TestCase
{
    public function test_it_matches_a_known_code(): void
    {
        $secret = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

        $this->assertSame('287082', Totp::code($secret, 59));
    }

    public function test_it_verifies_the_current_code(): void
    {
        $secret = Totp::generateSecret();
        $code = Totp::code($secret);

        $this->assertTrue(Totp::verify($secret, $code));
        $this->assertFalse(Totp::verify($secret, '000000', 0) && $code !== '000000');
        $this->assertFalse(Totp::verify($secret, 'abc'));
    }

    public function test_a_generated_secret_has_the_right_shape(): void
    {
        $secret = Totp::generateSecret();

        $this->assertSame(20, strlen($secret));
        $this->assertSame(1, preg_match('/^[A-Z2-7]+$/', $secret));
    }

    public function test_the_provisioning_uri_contains_the_secret(): void
    {
        $uri = Totp::provisioningUri('ABCDEF234567ABCD', 'you@example.com', 'FreeNetly Panel');

        $this->assertStringStartsWith('otpauth://totp/', $uri);
        $this->assertStringContainsString('secret=ABCDEF234567ABCD', $uri);
        $this->assertStringContainsString('issuer=FreeNetly%20Panel', $uri);
    }
}
