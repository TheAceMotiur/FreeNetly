<?php

namespace Tests\Feature;

use App\Mail\AdminLoginCode;
use App\Mail\UsageAlert;
use App\Models\AbandonedCart;
use App\Models\ActivityLog;
use App\Models\Addon;
use App\Models\Coupon;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use App\Services\InvoicePayment;
use App\Support\Cart;
use App\Support\UsageAlerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Tests\TestCase;

class GrowthToolsTest extends TestCase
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

    private function makePlan(array $attributes = []): HostingPlan
    {
        return HostingPlan::create(array_merge([
            'name' => 'Starter',
            'tagline' => 'Small plan',
            'price' => 10.00,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
        ], $attributes));
    }

    public function test_usage_alerts_go_out_once_at_80_and_once_at_90_percent(): void
    {
        $user = $this->makeUser();
        $account = HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => 'acc-1',
            'username' => 'siteuser',
            'domain' => 'site.test',
            'disk_used' => '850 MB',
            'disk_limit' => '1 GB',
            'status' => 'active',
        ]);

        $first = UsageAlerts::run();

        $this->assertSame(1, $first['checked']);
        $this->assertSame(1, $first['alerts']);
        $this->assertSame(80, $account->fresh()->usage_alert_level);
        Mail::assertSent(UsageAlert::class, 1);

        // Same usage again: no second 80% email.
        $second = UsageAlerts::run();

        $this->assertSame(0, $second['alerts']);
        Mail::assertSent(UsageAlert::class, 1);

        // 95% of 1 GB now sends the 90% email one time.
        $account->update(['disk_used' => '950 MB']);

        $third = UsageAlerts::run();

        $this->assertSame(1, $third['alerts']);
        $this->assertSame(90, $account->fresh()->usage_alert_level);
        Mail::assertSent(UsageAlert::class, 2);
        Mail::assertSent(UsageAlert::class, fn ($mail) => $mail->hasTo($user->email) && $mail->level === 90);

        // Admin list shows the near-limit account.
        $this->actingAs($this->makeUser(['role' => 'admin']));
        $this->get(route('admin.hosting-accounts.index'))
            ->assertOk()
            ->assertSee('site.test')
            ->assertSee('92.8%');
    }

    public function test_addon_is_added_to_cart_billed_on_the_invoice_and_active_when_paid(): void
    {
        $user = $this->makeUser();
        $plan = $this->makePlan(['price' => 10.00]);
        $addon = Addon::create(['name' => 'Extra 10 GB disk', 'description' => 'More room', 'price' => 5.00, 'is_active' => true, 'sort_order' => 0]);

        $this->actingAs($user);

        // The plans page offers the extra.
        $this->get(route('hosting.index'))->assertOk()->assertSee('Extra 10 GB disk');

        $this->post(route('cart.plans.add', $plan), ['domain' => 'addon.test', 'addons' => [$addon->id]])->assertRedirect();
        $this->assertSame(15.0, Cart::subtotal());
        $this->assertCount(1, Cart::all()['addons']);

        $this->get(route('cart.index'))->assertOk()->assertSee('Extra 10 GB disk');

        // Save the cart, so the order can be linked back to it.
        $this->post(route('cart.save'), ['email' => $user->email])->assertRedirect();

        $this->post(route('cart.place'))->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('15.00', (string) $invoice->amount);

        $addonOrder = Order::where('type', 'addon')->first();
        $this->assertNotNull($addonOrder);
        $this->assertSame('Extra 10 GB disk', $addonOrder->item_name);
        $this->assertSame('5.00', (string) $addonOrder->amount);
        $this->assertSame('pending', $addonOrder->status);

        // The saved cart is marked as converted.
        $saved = AbandonedCart::where('email', $user->email)->first();
        $this->assertNotNull($saved);
        $this->assertNotNull($saved->converted_at);

        // Paying the invoice activates the extra.
        app(InvoicePayment::class)->markPaid($invoice->fresh(), 'other', 'test');
        $this->assertSame('active', $addonOrder->fresh()->status);
    }

    public function test_customer_can_turn_on_two_step_login(): void
    {
        $user = $this->makeUser(['password' => 'secret-pass-1']);

        $this->actingAs($user);
        $this->put(route('profile.two-factor'), ['current_password' => 'wrong-password'])->assertSessionHasErrors('current_password');
        $this->assertFalse($user->fresh()->two_factor_login);

        $this->put(route('profile.two-factor'), ['current_password' => 'secret-pass-1'])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->two_factor_login);

        auth()->logout();

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('login.code'));

        $this->assertGuest();
        $this->assertTrue(session()->has('login.pending_user'));
        Mail::assertSent(AdminLoginCode::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_customer_without_two_step_login_logs_in_directly(): void
    {
        $user = $this->makeUser(['password' => 'secret-pass-1']);

        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('dashboard', absolute: false));

        $this->assertAuthenticatedAs($user);
        Mail::assertNotSent(AdminLoginCode::class);
    }

    public function test_closed_ticket_takes_one_rating_and_reports_show_support_quality(): void
    {
        $customer = $this->makeUser();
        $staff = $this->makeUser(['role' => 'support']);

        $ticket = Ticket::create([
            'user_id' => $customer->id,
            'subject' => 'Email is down',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $ticket->messages()->create(['user_id' => $customer->id, 'body' => 'My email does not work.', 'is_staff' => false, 'is_internal' => false]);
        $ticket->messages()->create(['user_id' => $staff->id, 'body' => 'We fixed the mailbox.', 'is_staff' => true, 'is_internal' => false]);

        $this->actingAs($customer);

        // An open ticket cannot be rated yet.
        $this->post(route('tickets.feedback', $ticket), ['rating' => 5])->assertSessionHas('error');
        $this->assertDatabaseCount('ticket_feedback', 0);

        $this->post(route('tickets.close', $ticket))->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->closed_at);

        $this->post(route('tickets.feedback', $ticket), ['rating' => 5, 'comment' => 'Fast help'])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('ticket_feedback', ['ticket_id' => $ticket->id, 'rating' => 5, 'comment' => 'Fast help']);

        // A second rating is refused.
        $this->post(route('tickets.feedback', $ticket), ['rating' => 1])->assertSessionHas('error');
        $this->assertDatabaseCount('ticket_feedback', 1);

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('5 / 5')->assertSee('Fast help');

        // Reports show support quality and the rating.
        $this->actingAs($this->makeUser(['role' => 'admin']));
        $this->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Support quality')
            ->assertSee('Average first reply')
            ->assertSee('Average rating (1 rated)')
            ->assertSee('Fast help')
            ->assertSee('5 / 5');
    }

    public function test_growth_numbers_cart_restore_and_offer_views(): void
    {
        // A rewarded referral and one used referral coupon.
        $referrer = $this->makeUser(['referral_rewarded_at' => now()]);
        Coupon::create(['code' => 'REF-ABC123', 'type' => 'fixed', 'value' => 5, 'is_active' => true, 'used_count' => 1, 'max_uses' => 1]);

        // An offer page counts a view.
        Coupon::create(['code' => 'OFFER10', 'type' => 'fixed', 'value' => 2, 'is_active' => true, 'used_count' => 0, 'max_uses' => 10]);

        $this->get(route('offers.show', 'OFFER10'))->assertOk()->assertSee('OFFER10');
        $this->assertDatabaseHas('offer_views', ['code' => 'OFFER10']);

        // A saved cart is counted, and the signed link marks it restored.
        $saved = AbandonedCart::create([
            'token' => 'restore-token-123',
            'email' => 'guest@example.test',
            'cart' => ['domains' => [], 'plans' => [], 'addons' => []],
            'coupon_code' => null,
        ]);
        $saved->forceFill(['reminded_at' => now()])->save();

        $url = URL::temporarySignedRoute('cart.restore', now()->addHour(), ['token' => $saved->token]);

        $this->get($url)->assertRedirect(route('cart.index'));
        $this->assertNotNull($saved->fresh()->restored_at);

        // Growth card on the reports page.
        $this->actingAs($this->makeUser(['role' => 'admin']));
        $this->get(route('admin.reports.index'))
            ->assertOk()
            ->assertSee('Growth')
            ->assertSee('Referrals rewarded')
            ->assertSee('1 / 1')
            ->assertSee('Saved carts')
            ->assertSee('Carts restored')
            ->assertSee('OFFER10');
    }

    public function test_activity_log_records_old_and_new_values_and_filters_by_area_and_date(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($admin);

        $this->post(route('admin.settings.business'), [
            'business_name' => 'FreeNetly LLC',
            'tax_label' => 'VAT',
            'tax_rate' => 10,
            'referral_reward' => 5,
            'staff_digest' => 1,
        ])->assertSessionHasNoErrors();

        $this->post(route('admin.settings.business'), [
            'business_name' => 'FreeNetly LLC',
            'tax_label' => 'VAT',
            'tax_rate' => 12,
            'referral_reward' => 5,
            'staff_digest' => 1,
        ])->assertSessionHasNoErrors();

        $log = ActivityLog::where('action', 'settings.updated')->latest('id')->first();

        $this->assertNotNull($log);
        $this->assertSame(['tax_rate'], array_keys($log->changes));
        $this->assertSame('10', $log->changes['tax_rate']['old']);
        $this->assertSame('12', $log->changes['tax_rate']['new']);

        // Area filter shows the saved setting change.
        $this->get(route('admin.activity.index', ['action' => 'settings']))
            ->assertOk()
            ->assertSee('settings.updated')
            ->assertSee('tax rate');

        // Another area hides it.
        $this->get(route('admin.activity.index', ['action' => 'invoice']))
            ->assertOk()
            ->assertDontSee('settings.updated');

        // A date range with no records shows the empty note.
        $this->get(route('admin.activity.index', ['from' => now()->addDay()->toDateString()]))
            ->assertOk()
            ->assertSee('No activity matches these filters.');
    }
}
