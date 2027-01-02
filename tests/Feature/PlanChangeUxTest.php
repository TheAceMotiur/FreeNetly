<?php

namespace Tests\Feature;

use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoicePayment;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class PlanChangeUxTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Http::preventStrayRequests();
    }

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Test '.Str::random(4),
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Starter',
            'tagline' => 'Small plan',
            'price' => 5.00,
            'features' => ['5 GB'],
            'is_active' => true,
            'sort_order' => 0,
            'whm_package' => 'starter',
        ], $attributes));
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function makeHosting(User $user, HostingPlan $plan, array $meta = []): Order
    {
        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => $plan->name.' hosting',
            'domain' => 'shop.test',
            'amount' => (float) $plan->price,
            'status' => 'active',
            'renews_at' => now()->addDays(10),
            'meta' => $meta,
        ]);

        HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '301',
            'username' => 'shop1',
            'domain' => 'shop.test',
            'package' => $plan->whm_package,
            'status' => 'active',
        ]);

        return $order;
    }

    public function test_dashboard_and_change_page_make_upgrades_and_downgrades_clear(): void
    {
        $user = $this->makeUser();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 5.00, 'features' => ['5 GB', '1 site']]);
        $pro = $this->makePlan(['name' => 'Pro', 'price' => 12.00, 'features' => ['20 GB', '5 sites'], 'sort_order' => 1]);
        $order = $this->makeHosting($user, $starter);

        // The hosting services table has a plan button next to the domain.
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Change plan')
            ->assertSee('/hosting/'.$order->id.'/change', false);

        $this->actingAs($user)
            ->get(route('hosting.change', $order))
            ->assertOk()
            ->assertSee('Current plan')
            ->assertSee('Upgrade — starts when you pay')
            ->assertSee('Downgrade — switches at the next renewal')
            ->assertSee('5 GB')
            ->assertSeeInOrder(['Upgrade to Pro', 'Schedule switch to Free'])
            ->assertSee('$2.33');
    }

    public function test_free_plan_upgrade_page_shows_the_first_month_price(): void
    {
        $user = $this->makeUser();
        // The app seeds one Free plan. Use it and add a paid plan.
        $free = HostingPlan::where('price', 0)->firstOrFail();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 5.00, 'sort_order' => 1]);
        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $free->id,
            'type' => 'hosting',
            'item_name' => 'Free hosting',
            'domain' => 'free.test',
            'amount' => 0,
            'status' => 'active',
            'renews_at' => null,
        ]);

        $this->actingAs($user)
            ->get(route('hosting.change', $order))
            ->assertOk()
            ->assertSee('Upgrades start at once')
            ->assertSee('first month')
            ->assertSee('$5.00')
            ->assertDontSee('Downgrade — switches at the next renewal');

        // Free plan orders show "Upgrade plan" on the dashboard.
        HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => '302',
            'username' => 'free1',
            'domain' => 'free.test',
            'package' => 'free',
            'status' => 'active',
        ]);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Upgrade plan');

        $this->actingAs($user)
            ->post(route('hosting.change.apply', $order), ['plan_id' => $starter->id])
            ->assertRedirect();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame('5.00', (string) $invoice->amount);
    }

    public function test_downgrade_can_be_scheduled_switched_and_cancelled(): void
    {
        $user = $this->makeUser();
        $other = $this->makeUser();
        $free = HostingPlan::where('price', 0)->firstOrFail();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 5.00]);
        $pro = $this->makePlan(['name' => 'Pro', 'price' => 12.00, 'sort_order' => 1]);
        $order = $this->makeHosting($user, $pro);

        // Schedule a downgrade to Starter.
        $this->actingAs($user)
            ->post(route('hosting.change.apply', $order), ['plan_id' => $starter->id])
            ->assertSessionHas('status', fn ($message) => str_contains((string) $message, 'switches to Starter'));

        $this->assertSame($starter->id, (int) $order->fresh()->meta['pending_plan_id']);

        $this->actingAs($user)
            ->get(route('hosting.change', $order))
            ->assertOk()
            ->assertSee('Scheduled switch')
            ->assertSee('Cancel switch')
            ->assertSee('Switch to Free instead');

        // Pick another downgrade: it replaces the first one.
        $this->actingAs($user)
            ->post(route('hosting.change.apply', $order), ['plan_id' => $free->id])
            ->assertSessionHas('status');

        $this->assertSame($free->id, (int) $order->fresh()->meta['pending_plan_id']);

        // The dashboard shows the pending switch with a cancel button.
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Switches to Free at the next renewal.')
            ->assertSee('Cancel switch');

        // Another customer cannot cancel it.
        $this->actingAs($other)
            ->post(route('hosting.change.cancel', $order))
            ->assertForbidden();

        $this->actingAs($user)
            ->post(route('hosting.change.cancel', $order))
            ->assertSessionHas('status', fn ($message) => str_contains((string) $message, 'cancelled'));

        $this->assertArrayNotHasKey('pending_plan_id', $order->fresh()->meta ?? []);
        $this->assertSame($pro->id, $order->fresh()->hosting_plan_id);

        $this->actingAs($user)
            ->get(route('hosting.change', $order))
            ->assertOk()
            ->assertDontSee('Scheduled switch');
    }

    public function test_a_paid_upgrade_replaces_a_scheduled_downgrade(): void
    {
        $user = $this->makeUser();
        $starter = $this->makePlan(['name' => 'Starter', 'price' => 5.00, 'whm_package' => 'starter']);
        $pro = $this->makePlan(['name' => 'Pro', 'price' => 12.00, 'whm_package' => 'pro', 'sort_order' => 1]);
        $max = $this->makePlan(['name' => 'Max', 'price' => 20.00, 'whm_package' => 'max', 'sort_order' => 2]);
        $order = $this->makeHosting($user, $pro, ['pending_plan_id' => $starter->id, 'pending_plan_name' => 'Starter']);

        $this->actingAs($user)
            ->post(route('hosting.change.apply', $order), ['plan_id' => $max->id])
            ->assertRedirect();

        $invoice = Invoice::latest('id')->firstOrFail();
        $this->assertSame('2.67', (string) $invoice->amount); // $8 diff × 10/30 days

        app(InvoicePayment::class)->markPaid($invoice, 'polar', 'ref-upgrade');

        $fresh = $order->fresh();
        $this->assertSame($max->id, $fresh->hosting_plan_id);
        $this->assertArrayNotHasKey('pending_plan_id', $fresh->meta ?? []);
        $this->assertSame('paid', $invoice->fresh()->status);
    }
}
