<?php

namespace Tests\Feature;

use App\Mail\StatusUpdate;
use App\Mail\TicketActivity;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Monitor;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\StatusComponent;
use App\Models\StatusIncident;
use App\Models\StatusSubscriber;
use App\Models\Ticket;
use App\Models\User;
use App\Support\InboundEmail;
use App\Services\NameSiloClient;
use App\Support\Notifier;
use App\Support\Settings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class OperationsExtrasTest extends TestCase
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

    private function makePlan(): HostingPlan
    {
        return HostingPlan::create([
            'name' => 'Starter',
            'tagline' => 'Small plan',
            'price' => 20.00,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
        ]);
    }

    public function test_domain_sync_refreshes_expiry_and_status_from_the_registrar(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'sandbox',
        ]);

        $user = $this->makeUser();
        $newExpiry = now()->addYears(2, )->startOfDay();

        $active = Domain::create([
            'user_id' => $user->id,
            'order_id' => null,
            'name' => 'sync-active.test',
            'tld' => 'test',
            'status' => 'active',
            'registrar' => 'namesilo',
            'registrar_order_id' => 'sync-active.test',
            'expires_at' => now()->addMonths(2),
        ]);

        $suspended = Domain::create([
            'user_id' => $user->id,
            'name' => 'sync-suspend.test',
            'tld' => 'test',
            'status' => 'active',
            'registrar' => 'namesilo',
            'registrar_order_id' => 'sync-suspend.test',
            'expires_at' => now()->addMonths(2),
        ]);

        $failed = Domain::create([
            'user_id' => $user->id,
            'name' => 'sync-failed.test',
            'tld' => 'test',
            'status' => 'active',
            'registrar' => 'namesilo',
            'registrar_order_id' => 'sync-failed.test',
            'expires_at' => now()->addMonths(2),
        ]);

        // A domain that moved out is never changed.
        $transferred = Domain::create([
            'user_id' => $user->id,
            'name' => 'sync-out.test',
            'tld' => 'test',
            'status' => 'transferred',
            'registrar' => 'namesilo',
            'registrar_order_id' => 'sync-out.test',
            'expires_at' => now()->addMonths(2),
        ]);

        // No registrar order: skipped, not checked.
        $unmanaged = Domain::create([
            'user_id' => $user->id,
            'name' => 'sync-manual.test',
            'tld' => 'test',
            'status' => 'active',
        ]);

        Http::fake(function ($request) {
            $path = (string) parse_url($request->url(), PHP_URL_PATH);
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
            $domain = (string) ($query['domain'] ?? '');

            if (str_ends_with($path, '/getDomainInfo')) {
                return match ($domain) {
                    'sync-active.test' => Http::response(['reply' => ['code' => '300', 'detail' => 'success', 'expires' => now()->addYears(2)->toDateString(), 'status' => 'Active']]),
                    'sync-suspend.test' => Http::response(['reply' => ['code' => '300', 'detail' => 'success', 'expires' => now()->addYears(2)->toDateString(), 'status' => 'Expired']]),
                    default => Http::response(['reply' => ['code' => '110', 'detail' => 'Domain not found in account']]),
                };
            }

            return Http::response(['reply' => ['code' => '300', 'detail' => 'success']]);
        });

        $this->artisan('domains:sync')->assertSuccessful();

        $active->refresh();
        $this->assertSame(now()->addYears(2)->toDateString(), $active->expires_at->toDateString());
        $this->assertSame('active', $active->status);
        $this->assertNotNull($active->registrar_synced_at);

        $suspended->refresh();
        $this->assertSame('suspended', $suspended->status);
        $this->assertSame(now()->addYears(2)->toDateString(), $suspended->expires_at->toDateString());

        // A registrar error leaves the saved row untouched and marks no sync time.
        $failed->refresh();
        $this->assertNull($failed->registrar_synced_at);
        $this->assertSame(now()->addMonths(2)->toDateString(), $failed->expires_at->toDateString());

        $transferred->refresh();
        $this->assertSame('transferred', $transferred->status);
        $this->assertNull($transferred->registrar_synced_at);

        $unmanaged->refresh();
        $this->assertNull($unmanaged->registrar_synced_at);

        // The admin button runs the same sync.
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.domains.index'))->assertOk()->assertSee('Sync with registrar');
        $this->post(route('admin.domains.sync'))->assertSessionHasNoErrors();
        $this->assertSame(now()->addYears(2)->toDateString(), $active->fresh()->expires_at->toDateString());

        // Without registrar details the sync reports an error, not a crash.
        config(['namesilo.api_key' => '']);
        $this->post(route('admin.domains.sync'))->assertSessionHas('error');
    }

    public function test_uptime_monitor_opens_and_resolves_a_status_incident(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $component = StatusComponent::create([
            'name' => 'Main website',
            'slug' => 'main-website',
            'status' => 'operational',
            'sort_order' => 0,
        ]);

        $this->post(route('status.subscribe'), ['email' => 'watcher@example.test'])->assertRedirect(route('status.index'));

        $this->actingAs($admin);
        $this->get(route('admin.monitors.index'))->assertOk()->assertSee('Uptime monitors.');

        $this->post(route('admin.monitors.store'), [
            'name' => 'Main site check',
            'url' => 'https://monitor.test',
            'component_id' => $component->id,
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $monitor = Monitor::where('name', 'Main site check')->first();
        $this->assertNotNull($monitor);
        $this->assertSame('unknown', $monitor->status);
        $this->assertTrue($monitor->is_active);
        $this->assertSame($component->id, $monitor->component_id);

        $code = 500;
        Http::fake(function () use (&$code) {
            return Http::response($code === 200 ? 'ok' : 'down', $code);
        });

        // First failure: monitor shows down, but no incident yet.
        $this->post(route('admin.monitors.check', $monitor))->assertSessionHas('error');
        $monitor->refresh();
        $this->assertSame('down', $monitor->status);
        $this->assertSame(1, $monitor->consecutive_failures);
        $this->assertNull($monitor->incident_id);
        $this->assertSame(0, StatusIncident::count());
        Mail::assertNotSent(StatusUpdate::class);

        // The scheduled check fails again: incident opens and subscribers get mail.
        $this->artisan('uptime:check')->assertSuccessful();

        $monitor->refresh();
        $this->assertSame(2, $monitor->consecutive_failures);
        $this->assertNotNull($monitor->incident_id);

        $incident = StatusIncident::find($monitor->incident_id);
        $this->assertNotNull($incident);
        $this->assertSame('Main site check is down', $incident->title);
        $this->assertSame('investigating', $incident->status);
        $this->assertContains($component->id, $incident->components);
        $this->assertSame(1, $incident->updates()->count());
        $this->assertSame('outage', $component->fresh()->status);

        Mail::assertSent(StatusUpdate::class, fn ($mail) => $mail->hasTo('watcher@example.test')
            && $mail->incident->title === 'Main site check is down'
            && str_contains($mail->update->body, 'https://monitor.test'));

        $this->get(route('status.index'))->assertOk()->assertSee('Main site check is down')->assertSee('Major outage');
        $this->get(route('admin.monitors.index'))->assertOk()->assertSee('Main site check is down');

        // Further failures do not open a second incident.
        $this->artisan('uptime:check')->assertSuccessful();
        $this->assertSame(1, StatusIncident::count());
        $this->assertSame(3, $monitor->fresh()->consecutive_failures);

        // Recovery: the incident resolves, the service is restored and subscribers get mail.
        $code = 200;
        $this->artisan('uptime:check')->assertSuccessful();

        $monitor->refresh();
        $this->assertSame('up', $monitor->status);
        $this->assertSame(0, $monitor->consecutive_failures);
        $this->assertNull($monitor->incident_id);
        $this->assertSame(200, $monitor->last_status_code);
        $this->assertNotNull($monitor->last_response_ms);

        $incident->refresh();
        $this->assertSame('resolved', $incident->status);
        $this->assertNotNull($incident->resolved_at);
        $this->assertSame(2, $incident->updates()->count());
        $this->assertSame('operational', $component->fresh()->status);
        Mail::assertSent(StatusUpdate::class, 2);

        // A paused monitor is not checked.
        $this->post(route('admin.monitors.update', $monitor), [
            'name' => 'Main site check',
            'url' => 'https://monitor.test',
            'component_id' => $component->id,
            'is_active' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($monitor->fresh()->is_active);

        $code = 500;
        $this->artisan('uptime:check')->assertSuccessful();
        $this->assertSame('up', $monitor->fresh()->status);

        // Support staff can open the page; customers cannot.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.monitors.index'))->assertOk();

        $this->actingAs($this->makeUser());
        $this->get(route('admin.monitors.index'))->assertForbidden();

        // Delete removes the monitor only.
        $this->actingAs($admin);
        $this->delete(route('admin.monitors.destroy', $monitor))->assertSessionHasNoErrors();
        $this->assertNull($monitor->fresh());
        $this->assertNotNull(StatusIncident::find($incident->id));
    }

    public function test_customer_email_reply_adds_a_ticket_message(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        // Set up the reply domain and webhook secret in Admin -> Integrations.
        $this->get(route('admin.integrations.index'))->assertOk()->assertSee('Email replies to tickets');

        $this->post(route('admin.integrations.inbound.update'), ['reply_domain' => 'replies.example.test'])
            ->assertSessionHasNoErrors();
        $this->post(route('admin.integrations.inbound.secret'))->assertSessionHasNoErrors();

        $secret = InboundEmail::secret();
        $this->assertNotSame('', $secret);

        // On a local host the URL normalizer makes links relative.
        $this->get(route('admin.integrations.index'))
            ->assertOk()
            ->assertSee('replies.example.test')
            ->assertSee('/webhooks/inbound-email/'.$secret, false);

        // Bad domain input is refused.
        $this->post(route('admin.integrations.inbound.update'), ['reply_domain' => 'not a domain'])
            ->assertSessionHasErrors('reply_domain');

        // Customer opens a ticket; staff reply sends an email with the Reply-To address.
        $customer = $this->makeUser(['name' => 'Mail Customer', 'email' => 'customer@example.test']);
        $ticket = Ticket::create([
            'user_id' => $customer->id,
            'subject' => 'Question about my site',
            'priority' => 'normal',
            'status' => 'open',
        ]);
        $staffMessage = $ticket->messages()->create([
            'user_id' => $admin->id,
            'body' => 'Can you send the error text?',
            'is_staff' => true,
        ]);
        $ticket->update(['status' => 'answered', 'first_responded_at' => now()]);

        Notifier::ticketActivity($ticket, $staffMessage);

        $expectedReplyTo = 'reply+'.$ticket->id.'-'.InboundEmail::token($ticket->id).'@replies.example.test';

        Mail::assertSent(TicketActivity::class, fn ($mail) => $mail->hasTo($customer->email)
            && $mail->toCustomer
            && $mail->replyToAddress === $expectedReplyTo
            && $mail->hasReplyTo($expectedReplyTo));

        $webhook = route('webhooks.inbound-email', ['secret' => $secret]);

        // Wrong secret: refused.
        $this->post('/webhooks/inbound-email/wrong-secret', [
            'to' => $expectedReplyTo,
            'from' => 'customer@example.test',
            'subject' => 'Re: Question about my site',
            'text' => 'Hello',
        ])->assertStatus(403);

        // Missing fields: refused.
        $this->post($webhook, ['to' => $expectedReplyTo])->assertStatus(422);

        // Right sender: the reply becomes a ticket message and reopens the ticket.
        $this->post($webhook, [
            'to' => 'Support <'.$expectedReplyTo.'>',
            'from' => 'Mail Customer <customer@example.test>',
            'subject' => 'Re: Question about my site',
            'text' => "The site shows this error.\n\n> Can you send the error text?\n> quoted line",
        ])->assertOk();

        $ticket->refresh();
        $this->assertSame('open', $ticket->status);
        $this->assertNull($ticket->closed_at);
        $latest = $ticket->messages()->reorder('id', 'desc')->first();
        $this->assertFalse((bool) $latest->is_staff);
        $this->assertSame($customer->id, $latest->user_id);
        $this->assertSame('The site shows this error.', $latest->body);
        $this->assertDatabaseHas('activity_logs', ['action' => 'ticket.email_reply']);

        // Another sender cannot add a message, even with the right address.
        $this->post($webhook, [
            'to' => $expectedReplyTo,
            'from' => 'stranger@example.test',
            'subject' => 'Re: Question about my site',
            'text' => 'Fake reply',
        ])->assertStatus(403);
        $this->assertSame(2, $ticket->messages()->count());

        // A forwarder that drops the Reply-To address still works by ticket number in the subject.
        $this->post($webhook, [
            'to' => 'support@example.test',
            'from' => 'customer@example.test',
            'subject' => 'Re: Ticket #'.$ticket->id.' — Question about my site',
            'text' => 'Second answer from email.',
        ])->assertOk();
        $this->assertSame(3, $ticket->messages()->count());
        $this->assertSame('Second answer from email.', $ticket->messages()->reorder('id', 'desc')->first()->body);

        // Unknown ticket address and unknown ticket number are ignored.
        $this->post($webhook, [
            'to' => 'reply+999999-deadbeefdeadbeef@replies.example.test',
            'from' => 'customer@example.test',
            'subject' => 'Re: nothing',
            'text' => 'Hello',
        ])->assertStatus(404);

        // Without a secret the webhook is off.
        Settings::set('inbound_email_secret', '');
        $this->post($webhook, [
            'to' => $expectedReplyTo,
            'from' => 'customer@example.test',
            'subject' => 'Re: Question about my site',
            'text' => 'Hello',
        ])->assertStatus(503);
    }

    public function test_save_offer_on_cancel_request_keeps_the_service_for_account_credit(): void
    {
        $plan = $this->makePlan();
        $user = $this->makeUser();

        $makeOrder = function (string $domain) use ($user, $plan): Order {
            return Order::create([
                'user_id' => $user->id,
                'hosting_plan_id' => $plan->id,
                'type' => 'hosting',
                'item_name' => 'Starter hosting',
                'domain' => $domain,
                'amount' => 20.00,
                'status' => 'active',
                'renews_at' => now()->addMonth(),
                'meta' => ['billing' => 'monthly'],
            ]);
        };

        $order = $makeOrder('save.test');

        // Admin sees the setting and can change it.
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('Save offer on cancel requests');
        $this->post(route('admin.settings.business'), ['retention_offer_percent' => '25'])->assertSessionHasNoErrors();
        $this->assertSame('25', Settings::get('retention_offer_percent'));
        $this->post(route('admin.settings.business'), ['retention_offer_percent' => '20'])->assertSessionHasNoErrors();

        // Customer asks to cancel: the request waits for staff, and the dashboard shows the offer.
        $this->actingAs($user);
        $this->post(route('orders.cancel-request', $order), ['reason' => 'Too expensive'])->assertSessionHasNoErrors();

        $refund = RefundRequest::where('type', 'cancel')->first();
        $this->assertNotNull($refund);
        $this->assertSame('pending', $refund->status);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Stay and get $4.00 account credit')
            ->assertSee('Accept offer and keep the service');

        // Someone else cannot take the offer.
        $this->actingAs($this->makeUser());
        $this->post(route('refunds.accept-offer', $refund))->assertForbidden();

        // Customer accepts: gets credit, request closes, service stays active.
        $this->actingAs($user);
        $this->post(route('refunds.accept-offer', $refund))->assertSessionHasNoErrors();

        $refund->refresh();
        $this->assertSame('withdrawn', $refund->status);
        $this->assertStringContainsString('$4.00 account credit', (string) $refund->admin_note);
        $this->assertSame('active', $order->fresh()->status);
        $this->assertSame('4.00', (string) $user->fresh()->credit_balance);
        $this->assertDatabaseHas('credit_transactions', [
            'user_id' => $user->id,
            'amount' => 4.00,
            'type' => 'retention',
        ]);

        // A second click does nothing.
        $this->post(route('refunds.accept-offer', $refund))->assertSessionHas('error');
        $this->assertSame('4.00', (string) $user->fresh()->credit_balance);

        // Staff cannot approve a saved request any more.
        $this->assertFalse($refund->fresh()->isPending());

        // With the offer off, no offer shows and no credit is given.
        Settings::set('retention_offer_percent', '0');
        $second = $makeOrder('save2.test');
        $this->actingAs($user);
        $this->post(route('orders.cancel-request', $second), ['reason' => 'No longer needed'])->assertSessionHasNoErrors();
        $secondRequest = RefundRequest::where('order_id', $second->id)->first();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('Accept offer and keep the service');
        $this->post(route('refunds.accept-offer', $secondRequest))->assertSessionHas('error');
        $this->assertSame('pending', $secondRequest->fresh()->status);
        $this->assertSame('4.00', (string) $user->fresh()->credit_balance);
    }

    public function test_namesilo_registrar_checks_availability_and_registers_domains(): void
    {
        config([
            'namesilo.api_key' => 'test-key',
            'namesilo.environment' => 'live',
            'namesilo.nameservers' => ['ns1.example.test', 'ns2.example.test'],
        ]);

        Http::fake([
            'https://www.namesilo.com/api/checkRegisterAvailability*' => Http::response([
                'reply' => [
                    'code' => '300',
                    'detail' => 'success',
                    'available' => [['domain' => 'fresh.com', 'price' => 9.99]],
                    'unavailable' => ['domain' => 'taken.com'],
                ],
            ]),
            'https://www.namesilo.com/api/registerDomain*' => Http::response([
                'reply' => ['code' => '300', 'detail' => 'success', 'domain' => 'fresh.com', 'order_amount' => 7.77],
            ]),
        ]);

        $client = app(NameSiloClient::class);
        $statuses = $client->availability(['fresh', 'taken'], ['com']);

        $this->assertSame('available', $statuses['fresh.com']);
        $this->assertSame('unavailable', $statuses['taken.com']);

        $result = $client->register([
            'name' => 'Jane Doe',
            'email' => 'jane@example.test',
            'company' => '',
            'address_line_1' => '1 Main St',
            'city' => 'Austin',
            'state' => 'TX',
            'postal_code' => '78701',
            'country' => 'us',
            'phone_cc' => '1',
            'phone' => '5125550100',
        ], 'fresh.com', 2);

        $this->assertSame('fresh.com', $result['order_id']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/registerDomain')) {
                return false;
            }

            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return ($query['version'] ?? '') === '1'
                && ($query['type'] ?? '') === 'json'
                && ($query['key'] ?? '') === 'test-key'
                && ($query['domain'] ?? '') === 'fresh.com'
                && ($query['years'] ?? '') === '2'
                && ($query['fn'] ?? '') === 'Jane'
                && ($query['ln'] ?? '') === 'Doe'
                && ($query['ns1'] ?? '') === 'ns1.example.test'
                && ($query['ph'] ?? '') === '+1.5125550100';
        });
    }
}
