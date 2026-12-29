<?php

namespace Tests\Feature;

use App\Models\DomainTld;
use App\Models\User;
use App\Support\DomainPricing;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

class DomainPricingAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    private function makeAdmin(): User
    {
        return User::create([
            'name' => 'Admin',
            'email' => 'admin-'.Str::lower(Str::random(6)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'admin',
        ]);
    }

    private function makeTld(string $tld, float $cost = 10.00): DomainTld
    {
        return DomainTld::create([
            'tld' => $tld,
            'registration_cost' => $cost,
            'renewal_cost' => $cost + 2,
            'transfer_cost' => $cost,
            'price' => 12.00,
            'renewal_price' => 14.00,
            'transfer_price' => 12.00,
            'label' => 'Domain extension',
            'is_highlight' => false,
            'is_custom_price' => false,
            'is_active' => true,
            'sort_order' => 1000,
            'imported_at' => now(),
        ]);
    }

    public function test_admin_controls_fees_profit_prices_highlights_and_sale_state(): void
    {
        $admin = $this->makeAdmin();
        $com = $this->makeTld('com');
        $this->makeTld('net');

        $this->actingAs($admin)
            ->get(route('admin.domain-pricing.index'))
            ->assertOk()
            ->assertSee('Domain pricing.')
            ->assertSee('.com');

        $this->post(route('admin.domain-pricing.rules'), [
            'fee_percent' => 6,
            'fee_fixed' => 0.60,
            'non_us_fee_percent' => 2,
            'include_non_us_fee' => '1',
            'profit' => 2,
        ])->assertRedirect()->assertSessionHas('status');

        // (10 + 2 + 0.60) / (1 - 0.08) = 13.6957 -> 13.70.
        $this->assertSame(13.70, DomainPricing::salePrice(10.00));

        $this->post(route('admin.domain-pricing.recalculate'))->assertSessionHas('status');
        $this->assertSame(13.70, $com->fresh()->price);
        $this->assertFalse($com->fresh()->is_custom_price);

        // Manual price, label, order, homepage highlight and active state.
        $this->patch(route('admin.domain-pricing.update', $com), [
            'price' => '99.99',
            'renewal_price' => '88.88',
            'transfer_price' => '77.77',
            'label' => 'The custom com',
            'sort_order' => 1,
            'is_highlight' => '1',
            'is_active' => '1',
        ])->assertSessionHas('status');

        $fresh = $com->fresh();
        $this->assertSame(99.99, $fresh->price);
        $this->assertSame(88.88, $fresh->renewal_price);
        $this->assertSame(77.77, $fresh->transfer_price);
        $this->assertTrue($fresh->is_custom_price);
        $this->assertTrue($fresh->is_highlight);
        $this->assertTrue($fresh->is_active);
        $this->assertSame('The custom com', $fresh->label);

        $this->get('/')
            ->assertOk()
            ->assertSee('$99.99')
            ->assertSee('The custom com');

        // Hide .com from sale. It leaves the homepage and the domain price list.
        $this->patch(route('admin.domain-pricing.update', $com), [
            'price' => '99.99',
            'renewal_price' => '88.88',
            'transfer_price' => '77.77',
            'label' => 'The custom com',
            'sort_order' => 1,
        ])->assertSessionHas('status');

        $this->assertFalse($com->fresh()->is_active);
        $this->assertFalse($com->fresh()->is_highlight);
        $this->assertArrayNotHasKey('com', DomainPricing::all());

        // Reset to automatic price.
        $this->post(route('admin.domain-pricing.auto', $com))->assertSessionHas('status');
        $this->assertSame(13.70, $com->fresh()->price);
        $this->assertFalse($com->fresh()->is_custom_price);
    }

    public function test_domain_pages_show_imported_tlds_before_admin_columns_exist(): void
    {
        $this->makeTld('com', 9.99);

        Schema::table('domain_tlds', function (Blueprint $table) {
            $table->dropColumn(['is_custom_price', 'is_active']);
        });

        $this->assertArrayHasKey('com', DomainPricing::all());

        $this->get('/')
            ->assertOk()
            ->assertSee('.com');

        $this->get('/domains')
            ->assertOk()
            ->assertSee('.com')
            ->assertSee('$12.00');
    }

    public function test_reimport_keeps_admin_edits_for_existing_extensions(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
            'polar.fee_percent' => 5.0,
            'polar.fee_fixed' => 0.50,
            'polar.non_us_fee_percent' => 1.5,
            'polar.include_non_us_fee' => true,
            'domains.profit' => 1.00,
            'domains.highlight_tlds' => ['com'],
        ]);

        $com = $this->makeTld('com', 10.00);
        $com->update([
            'price' => 99.99,
            'renewal_price' => 88.88,
            'transfer_price' => 77.77,
            'label' => 'Keep me',
            'is_highlight' => true,
            'is_active' => false,
            'is_custom_price' => true,
            'sort_order' => 3,
        ]);

        Http::fake([
            '*/getPrices*' => Http::response([
                'reply' => [
                    'code' => '300',
                    'detail' => 'success',
                    'pricing' => [
                        'com' => ['registration' => '8.00', 'renewal' => '9.00', 'transfer' => '8.00'],
                        'zzz' => ['registration' => '30.00', 'renewal' => '30.00', 'transfer' => '30.00'],
                    ],
                ],
            ]),
        ]);

        $this->artisan('domains:import')->assertSuccessful();

        $fresh = $com->fresh();
        $this->assertSame(8.00, $fresh->registration_cost);
        $this->assertSame(99.99, $fresh->price);
        $this->assertSame(88.88, $fresh->renewal_price);
        $this->assertSame(77.77, $fresh->transfer_price);
        $this->assertSame('Keep me', $fresh->label);
        $this->assertTrue($fresh->is_custom_price);
        $this->assertTrue($fresh->is_highlight);
        $this->assertFalse($fresh->is_active);
        $this->assertSame(3, $fresh->sort_order);

        $zzz = DomainTld::where('tld', 'zzz')->firstOrFail();
        $this->assertFalse($zzz->is_highlight);
        $this->assertTrue($zzz->is_active);
        $this->assertFalse($zzz->is_custom_price);
        // zzz: (30 + 1 + 0.50) / 0.935 = 33.6898 -> 33.69.
        $this->assertSame(33.69, $zzz->price);
    }
}
