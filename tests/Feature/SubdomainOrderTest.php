<?php

namespace Tests\Feature;

use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Support\Cart;
use App\Support\Subdomains;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class SubdomainOrderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    private function makeUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Test '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Free',
            'tagline' => 'Small plan',
            'price' => 0,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
            'whm_package' => 'free',
        ], $attributes));
    }

    public function test_plan_card_offers_a_free_subdomain_and_adds_it_to_the_cart(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan();

        $this->actingAs($user)
            ->get(route('hosting.index'))
            ->assertOk()
            ->assertSee('Or use a free subdomain')
            ->assertSee('netly.im');

        $this->actingAs($user)
            ->post(route('cart.plans.add', $plan), [
                'subdomain' => 'MyHome',
                'subdomain_base' => 'netly.im',
            ])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $cart = Cart::all();
        $this->assertSame('myhome.netly.im', $cart['plans'][0]['domain']);
        $this->assertTrue($cart['plans'][0]['subdomain']);

        $this->actingAs($user)
            ->get(route('cart.index'))
            ->assertOk()
            ->assertSee('myhome.netly.im')
            ->assertSee('Free subdomain');
    }

    public function test_bad_reserved_and_taken_subdomains_are_rejected(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan();

        Order::create([
            'user_id' => $this->makeUser()->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'taken.netly.im',
            'amount' => 0,
            'status' => 'pending',
        ]);

        $cases = [
            ['subdomain' => 'www', 'subdomain_base' => 'netly.im', 'error' => 'is reserved'],
            ['subdomain' => 'ab', 'subdomain_base' => 'netly.im', 'error' => '3 to 30 characters'],
            ['subdomain' => '-bad', 'subdomain_base' => 'netly.im', 'error' => 'letters, numbers and hyphens'],
            ['subdomain' => 'taken', 'subdomain_base' => 'netly.im', 'error' => 'already taken'],
            ['subdomain' => 'mysite', 'subdomain_base' => 'example.com', 'error' => 'Pick a free subdomain ending'],
        ];

        foreach ($cases as $case) {
            $expected = $case['error'];
            unset($case['error']);

            $this->actingAs($user)
                ->from(route('hosting.index'))
                ->post(route('cart.plans.add', $plan), $case)
                ->assertRedirect(route('hosting.index'))
                ->assertSessionHas('error', fn ($message) => str_contains((string) $message, $expected));
        }

        // No domain and no subdomain: validation asks for the domain.
        $this->actingAs($user)
            ->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['domain' => '', 'subdomain' => '', 'subdomain_base' => ''])
            ->assertRedirect(route('hosting.index'))
            ->assertSessionHasErrors('domain');

        $this->assertSame([], Cart::all()['plans']);

        // A cancelled order frees the name again.
        Order::create([
            'user_id' => $user->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'freeup.netly.im',
            'amount' => 0,
            'status' => 'cancelled',
        ]);

        $this->actingAs($user)
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'freeup', 'subdomain_base' => 'netly.im'])
            ->assertSessionHasNoErrors();

        $this->assertSame('freeup.netly.im', Cart::all()['plans'][0]['domain']);
    }

    public function test_checkout_creates_a_hosting_order_with_the_free_subdomain(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan();

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $plan), ['subdomain' => 'myhome', 'subdomain_base' => 'netly.im'])
            ->assertSessionHasNoErrors();
        $this->post(route('cart.place'))->assertRedirect();

        $order = Order::latest('id')->firstOrFail();

        $this->assertSame('myhome.netly.im', $order->domain);
        $this->assertSame($user->id, $order->user_id);
        $this->assertTrue((bool) ($order->meta['subdomain'] ?? false));
        $this->assertSame([], Cart::all()['plans']);
    }

    public function test_checkout_blocks_a_subdomain_that_became_taken_after_it_went_in_the_cart(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan(['price' => 10]);

        $this->actingAs($user);
        $this->post(route('cart.plans.add', $plan), ['subdomain' => 'race', 'subdomain_base' => 'netly.im'])
            ->assertSessionHasNoErrors();

        // Another customer takes the name before this customer places the order.
        Order::create([
            'user_id' => $this->makeUser()->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'race.netly.im',
            'amount' => 0,
            'status' => 'pending',
        ]);

        $before = Invoice::count();

        $this->actingAs($user)
            ->post(route('cart.place'))
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'already taken'));

        $this->assertSame($before, Invoice::count());
        $this->assertSame(1, Order::where('domain', 'race.netly.im')->count());
        // The item stays in the cart so the customer can remove it and pick another name.
        $this->assertSame('race.netly.im', Cart::all()['plans'][0]['domain']);
    }

    public function test_admin_can_set_base_domains_and_turn_free_subdomains_off(): void
    {
        $admin = $this->makeUser(['role' => 'admin', 'is_admin' => true]);
        $customer = $this->makeUser();
        $plan = $this->makePlan();

        $this->actingAs($admin)
            ->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Free subdomains')
            ->assertSee('netly.im');

        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains'), [
                'enabled' => '1',
                'bases' => "netly.im\nfree.netly.im",
            ])
            ->assertSessionHas('status');

        $this->assertTrue(Subdomains::enabled());
        $this->assertSame(['netly.im', 'free.netly.im'], Subdomains::bases());

        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains'), [
                'enabled' => '1',
                'bases' => 'not a domain',
            ])
            ->assertSessionHasErrors('bases');

        // Save with the checkbox off: the option disappears from the plan card.
        $this->actingAs($admin)
            ->post(route('admin.settings.subdomains'), ['bases' => 'netly.im'])
            ->assertSessionHas('status');

        $this->assertFalse(Subdomains::enabled());
        $this->assertSame(['netly.im'], Subdomains::bases());

        $this->actingAs($customer)
            ->get(route('hosting.index'))
            ->assertOk()
            ->assertDontSee('Or use a free subdomain');

        $this->actingAs($customer)
            ->from(route('hosting.index'))
            ->post(route('cart.plans.add', $plan), ['subdomain' => 'myhome', 'subdomain_base' => 'netly.im'])
            ->assertSessionHas('error', fn ($message) => str_contains((string) $message, 'not available'));
    }
}
