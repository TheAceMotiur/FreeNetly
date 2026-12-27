<?php

namespace Tests\Feature;

use App\Mail\InvoicePaid;
use App\Mail\StatusUpdate;
use App\Models\ApiKey;
use App\Models\Domain;
use App\Models\EmailLog;
use App\Models\EmailTemplate;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\StatusComponent;
use App\Models\StatusIncident;
use App\Models\StatusSubscriber;
use App\Models\Ticket;
use App\Models\User;
use App\Support\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class NewFeaturesTest extends TestCase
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

    private function makePaidInvoice(User $user, string $number = 'INV-TEST-1', float $amount = 10.00): Invoice
    {
        return Invoice::create([
            'user_id' => $user->id,
            'number' => $number,
            'amount' => $amount,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'due_date' => now()->toDateString(),
        ]);
    }

    public function test_status_page_lets_staff_post_incidents_and_emails_subscribers(): void
    {
        $this->get(route('status.index'))->assertOk()->assertSee('System status');

        $this->post(route('status.subscribe'), ['email' => 'watcher@example.test'])->assertRedirect(route('status.index'));
        $subscriber = StatusSubscriber::where('email', 'watcher@example.test')->first();
        $this->assertNotNull($subscriber);

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.status.index'))->assertOk()->assertSee('Status page');

        $this->post(route('admin.status.components.store'), [
            'name' => 'Shared hosting',
            'description' => 'Websites and databases',
            'status' => 'outage',
            'sort_order' => 1,
        ])->assertSessionHasNoErrors();

        $component = StatusComponent::where('name', 'Shared hosting')->first();
        $this->assertNotNull($component);

        $this->get(route('status.index'))->assertOk()->assertSee('Shared hosting')->assertSee('Major outage');

        $this->post(route('admin.status.incidents.store'), [
            'title' => 'Slow websites on shared hosting',
            'body' => 'We are checking the database servers.',
            'severity' => 'major',
            'status' => 'investigating',
            'components' => [$component->id],
        ])->assertSessionHasNoErrors();

        $incident = StatusIncident::where('title', 'Slow websites on shared hosting')->first();
        $this->assertNotNull($incident);
        $this->assertSame(1, $incident->updates()->count());

        Mail::assertSent(StatusUpdate::class, fn ($mail) => $mail->hasTo('watcher@example.test')
            && $mail->incident->id === $incident->id);
        Mail::assertSent(StatusUpdate::class, fn ($mail) => str_contains($mail->unsubscribeUrl, '/status/unsubscribe/'));

        $this->post(route('admin.status.incidents.update', $incident), [
            'status' => 'resolved',
            'body' => 'The database servers are fast again.',
        ])->assertSessionHasNoErrors();

        $this->assertSame('resolved', $incident->fresh()->status);
        $this->assertNotNull($incident->fresh()->resolved_at);
        $this->assertSame(2, $incident->updates()->count());
        Mail::assertSent(StatusUpdate::class, 2);

        $this->get(route('status.index'))->assertOk()->assertSee('Slow websites on shared hosting')->assertSee('Past incidents');

        // Unsubscribe with the token removes the subscriber.
        $this->get(route('status.unsubscribe', $subscriber->token))->assertRedirect(route('status.index'));
        $this->assertDatabaseMissing('status_subscribers', ['email' => 'watcher@example.test']);

        // Support staff can open the status tools; customers cannot.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.status.index'))->assertOk();

        $this->actingAs($this->makeUser());
        $this->get(route('admin.status.index'))->assertForbidden();
    }

    public function test_invoice_pdf_downloads_for_the_owner_and_staff_only(): void
    {
        $user = $this->makeUser(['name' => 'Pdf Buyer']);
        $invoice = $this->makePaidInvoice($user, 'INV-PDF-1', 12.50);

        Order::create([
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'pdf.test',
            'amount' => 12.50,
            'status' => 'active',
        ]);

        $this->actingAs($user);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Download PDF');

        $response = $this->get(route('invoices.pdf', $invoice));
        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('invoice-INV-PDF-1.pdf', (string) $response->headers->get('Content-Disposition'));

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('INV-PDF-1', $pdf);
        $this->assertStringContainsString('Pdf Buyer', $pdf);
        $this->assertStringContainsString('Starter hosting', $pdf);
        $this->assertStringEndsWith('%%EOF', $pdf);

        // Another customer cannot download it.
        $this->actingAs($this->makeUser());
        $this->get(route('invoices.pdf', $invoice))->assertForbidden();

        // Staff can download it too.
        $this->actingAs($this->makeUser(['role' => 'admin']));
        $this->get(route('invoices.pdf', $invoice))->assertOk();
    }

    public function test_ticket_sla_sets_due_time_and_alerts_staff_when_reply_is_late(): void
    {
        $customer = $this->makeUser();
        $admin = $this->makeUser(['role' => 'admin']);

        $this->actingAs($customer);
        $this->post(route('tickets.store'), [
            'subject' => 'Site is down',
            'priority' => 'high',
            'body' => 'My website does not open.',
        ])->assertSessionHasNoErrors();

        $ticket = Ticket::where('subject', 'Site is down')->first();
        $this->assertNotNull($ticket);
        $this->assertNotNull($ticket->sla_due_at);
        $this->assertNull($ticket->first_responded_at);

        // High priority default target is 8 hours.
        $hours = now()->diffInMinutes($ticket->sla_due_at) / 60;
        $this->assertEqualsWithDelta(8.0, $hours, 0.1);

        $this->get(route('tickets.show', $ticket))->assertOk()->assertSee('Reply due by');

        // Time passes without a reply: the check command marks and alerts.
        $ticket->forceFill(['sla_due_at' => now()->subHour()])->save();
        $this->artisan('tickets:sla-check')->assertSuccessful();
        $this->assertNotNull($ticket->fresh()->sla_alerted_at);

        // Running the command again does not alert twice.
        $firstAlert = $ticket->fresh()->sla_alerted_at;
        $this->artisan('tickets:sla-check')->assertSuccessful();
        $this->assertEquals($firstAlert, $ticket->fresh()->sla_alerted_at);

        // Staff see the overdue ticket, the overdue filter and the badge.
        $this->actingAs($admin);
        $this->get(route('admin.tickets.index', ['overdue' => 1]))->assertOk()->assertSee('Site is down')->assertSee('Overdue');
        $this->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('Reply overdue');

        // The first staff reply stops the timer.
        $this->post(route('admin.tickets.reply', $ticket), ['body' => 'We are looking at it now.'])->assertSessionHasNoErrors();
        $this->assertNotNull($ticket->fresh()->first_responded_at);

        // The staff reply itself may not count as a customer rating; the ticket now shows the reply time.
        $this->get(route('admin.tickets.show', $ticket))->assertOk()->assertSee('First reply');
    }

    public function test_customer_can_create_use_and_revoke_api_keys(): void
    {
        $user = $this->makeUser(['name' => 'Api User']);
        $other = $this->makeUser();

        Domain::create([
            'user_id' => $user->id,
            'name' => 'apiuser.test',
            'tld' => 'test',
            'status' => 'active',
        ]);

        Domain::create([
            'user_id' => $other->id,
            'name' => 'otheruser.test',
            'tld' => 'test',
            'status' => 'active',
        ]);

        $this->actingAs($user);
        $this->get(route('api-keys.index'))->assertOk()->assertSee('API keys');

        $this->post(route('api-keys.store'), ['name' => 'Backup script'])->assertRedirect(route('api-keys.index'));

        $plain = session('new_api_key');
        $this->assertIsString($plain);
        $this->assertStringStartsWith('onl_', $plain);

        $key = ApiKey::first();
        $this->assertNotNull($key);
        $this->assertSame($user->id, $key->user_id);
        $this->assertSame(hash('sha256', $plain), $key->token_hash);
        $this->assertNotSame($plain, $key->token_hash);

        auth()->logout();

        // No key: refused.
        $this->getJson('/api/v1/me')->assertStatus(401);

        // A wrong key: refused.
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer onl_wrong'])->assertStatus(401);

        // Bearer header works and only shows this user's data.
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonPath('data.email', $user->email);

        $this->getJson('/api/v1/domains', ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'apiuser.test');

        // X-API-Key header works too.
        $this->getJson('/api/v1/domains', ['X-API-Key' => $plain])
            ->assertOk()
            ->assertJsonPath('data.0.name', 'apiuser.test');

        $this->assertNotNull($key->fresh()->last_used_at);

        // Invoices and orders work and stay private.
        $invoice = $this->makePaidInvoice($user, 'INV-API-1', 10.00);
        $this->getJson('/api/v1/invoices', ['Authorization' => 'Bearer '.$plain])
            ->assertOk()
            ->assertJsonPath('data.0.number', 'INV-API-1');

        // Revoke the key: it stops working at once.
        $this->actingAs($user);
        $this->post(route('api-keys.revoke', $key))->assertSessionHasNoErrors();
        $this->assertNotNull($key->fresh()->revoked_at);

        auth()->logout();
        $this->getJson('/api/v1/me', ['Authorization' => 'Bearer '.$plain])->assertStatus(401);

        // Another customer cannot revoke a key that is not theirs.
        [$otherKey] = ApiKey::issue($other, 'Other key');
        $this->actingAs($user);
        $this->post(route('api-keys.revoke', $otherKey))->assertForbidden();
    }

    public function test_revenue_report_shows_income_churn_and_renewals(): void
    {
        $customer = $this->makeUser(['name' => 'Paying Customer']);
        $this->makePaidInvoice($customer, 'INV-REV-1', 50.00);

        $plan = $this->makePlan();

        // One live service and one cancelled service in this month.
        Order::create([
            'user_id' => $customer->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'stay.test',
            'amount' => 10.00,
            'status' => 'active',
            'renews_at' => now()->addMonth(),
        ]);

        $cancelled = Order::create([
            'user_id' => $customer->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'gone.test',
            'amount' => 10.00,
            'status' => 'active',
            'renews_at' => now()->addMonth(),
        ]);
        $cancelled->forceFill(['status' => 'cancelled'])->save();

        // One renewal order, paid, this month.
        Order::create([
            'user_id' => $customer->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting renewal',
            'domain' => 'stay.test',
            'amount' => 10.00,
            'status' => 'active',
            'meta' => ['renewal' => true],
        ]);

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.reports.index'))->assertOk()->assertSee('Revenue &amp; churn report', false);

        $this->get(route('admin.reports.revenue'))
            ->assertOk()
            ->assertSee('Revenue and churn.')
            ->assertSee('$50.00')
            ->assertSee('Churn rate by month')
            ->assertSee('Renewal rate')
            ->assertSee('Month by month');

        // Billing staff can open reports; customers cannot.
        $this->actingAs($this->makeUser(['role' => 'billing']));
        $this->get(route('admin.reports.revenue'))->assertOk();

        $this->actingAs($this->makeUser());
        $this->get(route('admin.reports.revenue'))->assertForbidden();
    }

    public function test_email_template_editor_changes_subject_and_body_and_can_reset(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $customer = $this->makeUser(['name' => 'Template Tester']);
        $invoice = $this->makePaidInvoice($customer, 'INV-TPL-1', 10.00);

        $this->actingAs($admin);
        $this->get(route('admin.email-templates.index'))->assertOk()->assertSee('Paid invoice');

        $this->get(route('admin.email-templates.edit', 'InvoicePaid'))
            ->assertOk()
            ->assertSee('{invoice_number}')
            ->assertSee('{customer_name}');

        $this->post(route('admin.email-templates.update', 'InvoicePaid'), [
            'subject' => 'Paid: {invoice_number}',
            'body' => '<p>Hello {customer_name}, invoice {invoice_number} is paid. Thanks!</p>',
            'is_active' => '1',
        ])->assertSessionHasNoErrors();

        $template = EmailTemplate::where('key', 'InvoicePaid')->first();
        $this->assertNotNull($template);
        $this->assertTrue($template->is_active);

        Notifier::invoicePaid($invoice);

        Mail::assertSent(InvoicePaid::class, function ($mail) use ($customer, $invoice) {
            return $mail->hasTo($customer->email)
                && $mail->subject === 'Paid: INV-TPL-1'
                && str_contains($mail->render(), 'Hello Template Tester, invoice INV-TPL-1 is paid. Thanks!');
        });

        // The email log shows the custom subject.
        $log = EmailLog::latest('id')->first();
        $this->assertSame('Paid: INV-TPL-1', $log->subject);

        // Support staff cannot open the template editor.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.email-templates.index'))->assertForbidden();

        // Turn the template off: the built-in email comes back.
        $this->actingAs($admin);
        $this->post(route('admin.email-templates.update', 'InvoicePaid'), [
            'subject' => 'Paused: {invoice_number}',
            'body' => '<p>Paused custom body</p>',
            'is_active' => '0',
        ])->assertSessionHasNoErrors();
        $this->assertFalse($template->fresh()->is_active);

        Notifier::invoicePaid($invoice);
        Mail::assertSent(InvoicePaid::class, fn ($mail) => $mail->hasTo($customer->email)
            && $mail->subject === 'Invoice INV-TPL-1 is paid');

        // Reset removes the custom template.
        $this->delete(route('admin.email-templates.destroy', 'InvoicePaid'))->assertRedirect(route('admin.email-templates.index'));
        $this->assertDatabaseMissing('email_templates', ['key' => 'InvoicePaid']);

        Notifier::invoicePaid($invoice);
        Mail::assertSent(InvoicePaid::class, 3);
    }

    public function test_new_pages_open_for_customers_and_staff(): void
    {
        $user = $this->makeUser();
        $invoice = $this->makePaidInvoice($user, 'INV-PAGE-1', 10.00);

        $this->get(route('status.index'))->assertOk()->assertSee('System status.');

        $this->actingAs($user);
        $this->get(route('api-keys.index'))->assertOk()->assertSee('Make an API key');
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Download PDF');

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.status.index'))->assertOk()->assertSee('Post an incident');
        $this->get(route('admin.email-templates.index'))->assertOk()->assertSee('Built-in text');
        $this->get(route('admin.reports.revenue'))->assertOk()->assertSee('Month by month');
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('Reply time for high priority tickets');
        $this->get(route('admin.tickets.index'))->assertOk()->assertSee('Overdue');
    }
}
