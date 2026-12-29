<?php

namespace Tests\Feature;

use App\Models\DomainTld;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class DomainCatalogueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    public function test_import_stores_all_namesilo_tlds_with_polar_fees_and_profit_and_updates_home_highlights(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
            'polar.fee_percent' => 5.0,
            'polar.fee_fixed' => 0.50,
            'polar.non_us_fee_percent' => 1.5,
            'polar.include_non_us_fee' => true,
            'domains.profit' => 1.00,
            'domains.highlight_tlds' => ['com', 'ai', 'shop'],
        ]);

        Http::fake([
            '*/getPrices*' => Http::response([
                'request' => ['operation' => 'getPrices'],
                'reply' => [
                    'code' => '300',
                    'detail' => 'success',
                    'pricing' => [
                        'com' => ['registration' => '9.99', 'renewal' => '12.99', 'transfer' => '9.99'],
                        'ai' => ['registration' => '60.00', 'renewal' => '70.00', 'transfer' => '60.00'],
                        'shop' => ['registration' => '20.00', 'renewal' => '25.00', 'transfer' => '20.00'],
                        'zzz' => ['registration' => '30.00', 'renewal' => '30.00', 'transfer' => '30.00'],
                    ],
                ],
            ]),
        ]);

        $this->artisan('domains:import')->assertSuccessful();

        $this->assertSame(4, DomainTld::count());
        $com = DomainTld::where('tld', 'com')->firstOrFail();

        // com registration: (9.99 + 1.00 + 0.50) / (1 - 0.065) = 12.2888 -> 12.29.
        $this->assertSame(12.29, $com->price);
        // com renewal: (12.99 + 1.00 + 0.50) / 0.935 = 15.4973 -> 15.50.
        $this->assertSame(15.50, $com->renewal_price);
        $this->assertTrue($com->is_highlight);
        $this->assertFalse(DomainTld::where('tld', 'zzz')->firstOrFail()->is_highlight);

        // Homepage highlights come from the imported featured TLDs with new prices.
        $this->get('/')
            ->assertOk()
            ->assertSee('$12.29')
            ->assertSee('.com')
            ->assertSee('.ai')
            ->assertSee('.shop')
            ->assertDontSee('.zzz');

        // The full price list shows every imported extension.
        $this->get('/domains')
            ->assertOk()
            ->assertSee('.com')
            ->assertSee('.zzz')
            ->assertSee('$33.69'); // zzz: (30 + 1.50) / 0.935 = 33.6898 -> 33.69.

        // Renewal invoice uses the imported renewal price.
        $owner = User::create([
            'name' => 'Domain Owner',
            'email' => 'owner-'.Str::lower(Str::random(6)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ]);

        $domain = \App\Models\Domain::create([
            'user_id' => $owner->id,
            'name' => 'example.com',
            'tld' => 'com',
            'status' => 'active',
            'registrar' => 'manual',
            'registered_at' => now()->subYear(),
            'expires_at' => now()->addDays(10),
        ]);

        $this->actingAs($owner)->post(route('renewals.domain', $domain))->assertRedirect();
        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame(15.50, (float) $invoice->amount);
    }

    public function test_admin_can_import_tlds_from_integrations(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
        ]);

        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin-'.Str::lower(Str::random(6)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);

        Http::fake([
            '*/getPrices*' => Http::response([
                'reply' => [
                    'code' => '300',
                    'detail' => 'success',
                    'pricing' => [
                        ['tld' => 'com', 'registration' => '10.00', 'renewal' => '12.00', 'transfer' => '10.00'],
                    ],
                ],
            ]),
        ]);

        $this->actingAs($admin)
            ->post(route('admin.integrations.namesilo.import-tlds'))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertDatabaseHas('domain_tlds', ['tld' => 'com', 'is_highlight' => true]);
    }
}
