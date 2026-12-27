<?php

namespace Tests\Feature;

use App\Mail\AutoRenewNotice as AutoRenewNoticeMail;
use App\Mail\ReferralReward as ReferralRewardMail;
use App\Mail\RefundUpdate;
use App\Mail\StaffDigest;
use App\Models\CreditTransaction;
use App\Models\Domain;
use App\Models\DomainTransfer;
use App\Models\EmailLog;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\Ticket;
use App\Models\User;
use App\Services\InvoicePayment;
use App\Support\Credit;
use App\Support\Notifier;
use App\Support\Settings;
use App\Support\TwoFactor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnhancementsTest extends TestCase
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

    public function test_refund_request_is_refunded_at_polar_and_invoice_gets_a_credit_note(): void
    {
        config(['polar.access_token' => 'test-token', 'polar.environment' => 'sandbox']);
        Http::fake(['*/v1/refunds/*' => Http::response(['id' => 'ref_123'], 201)]);

        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-POL-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'payment_method' => 'polar',
            'payment_reference' => 'ord_pol_1',
            'due_date' => now()->toDateString(),
        ]);

        $order = Order::create([
            'invoice_id' => $invoice->id,
            'user_id' => $user->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'refund.test',
            'amount' => 10.00,
            'status' => 'active',
            'meta' => ['billing' => 'monthly'],
        ]);

        $account = HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => 'acc-9',
            'username' => 'refunduser',
            'domain' => 'refund.test',
            'status' => 'active',
        ]);

        $this->actingAs($user);

        // Another customer cannot ask for a refund on this invoice.
        $this->post(route('refunds.store', $invoice), ['reason' => 'Not happy'])->assertRedirect();
        $refund = RefundRequest::first();
        $this->assertNotNull($refund);
        $this->assertSame('pending', $refund->status);
        $this->assertSame('10.00', (string) $refund->amount);

        auth()->logout();
        $this->actingAs($this->makeUser(['role' => 'admin']));

        $this->get(route('admin.refunds.index'))->assertOk()->assertSee('Not happy');

        $this->post(route('admin.refunds.approve', $refund), ['admin_note' => 'Sorry for the trouble'])->assertSessionHasNoErrors();

        $refund->refresh();
        $this->assertSame('approved', $refund->status);
        $this->assertSame('Polar refund ref_123', $refund->refund_reference);

        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status);
        $this->assertNotNull($invoice->credit_note_number);
        $this->assertNotNull($invoice->credited_at);

        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('suspended', $account->fresh()->status);

        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1/refunds/')
            && $request['order_id'] === 'ord_pol_1'
            && $request['amount'] === 1000);

        Mail::assertSent(RefundUpdate::class, fn ($mail) => $mail->hasTo($user->email) && $mail->refundRequest->status === 'approved');
    }

    public function test_customer_can_request_a_refund_and_withdraw_it(): void
    {
        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-REF-9',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'due_date' => now()->toDateString(),
        ]);

        $this->actingAs($user);
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Request a refund');

        $this->post(route('refunds.store', $invoice), ['reason' => 'Changed my mind'])->assertSessionHasNoErrors();
        $refund = RefundRequest::first();

        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Pending')->assertSee('Withdraw request');

        $this->post(route('refunds.withdraw', $refund))->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $refund->fresh()->status);
    }

    public function test_cancel_service_request_stops_the_hosting_service_when_approved(): void
    {
        $user = $this->makeUser();
        $order = Order::create([
            'user_id' => $user->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'cancel.test',
            'amount' => 10.00,
            'status' => 'active',
            'renews_at' => now()->addDays(20),
            'meta' => ['billing' => 'monthly'],
        ]);

        $account = HostingAccount::create([
            'user_id' => $user->id,
            'remote_id' => 'acc-cancel',
            'username' => 'canceluser',
            'domain' => 'cancel.test',
            'status' => 'active',
        ]);

        $this->actingAs($user);
        $this->post(route('orders.cancel-request', $order), ['reason' => 'No longer needed'])->assertSessionHasNoErrors();

        $refund = RefundRequest::first();
        $this->assertSame('cancel', $refund->type);
        $this->assertSame($order->id, $refund->order_id);

        auth()->logout();
        $this->actingAs($this->makeUser(['role' => 'admin']));
        $this->post(route('admin.refunds.approve', $refund))->assertSessionHasNoErrors();

        $this->assertSame('approved', $refund->fresh()->status);
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->assertSame('suspended', $account->fresh()->status);
        Mail::assertSent(RefundUpdate::class, fn ($mail) => $mail->hasTo($user->email));
    }

    public function test_domain_transfer_in_starts_when_paid_and_transfer_out_code_shows_on_dashboard(): void
    {
        config([
            'resellerclub.reseller_id' => '12345',
            'resellerclub.api_key' => 'test-key',
            'resellerclub.environment' => 'sandbox',
        ]);

        Http::fake([
            '*/customers/signup.json*' => Http::response(['customer-id' => '55']),
            '*/contacts/add.json*' => Http::response(['contact-id' => '77']),
            '*/domains/transfer.json*' => Http::response(['entityid' => '9001']),
        ]);

        $user = $this->makeUser();

        $this->actingAs($user);
        $this->post(route('domains.transfer.store'), [
            'name' => 'mytransfer',
            'tld' => 'com',
            'auth_code' => 'EPP-IN-1',
            'contact_name' => 'Transfer User',
            'contact_email' => $user->email,
            'contact_address' => '1 Test Street',
            'contact_city' => 'Testville',
            'contact_state' => 'TS',
            'contact_postal_code' => '12345',
            'contact_country' => 'US',
            'contact_phone_cc' => '1',
            'contact_phone' => '5551234567',
        ])->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertNotNull($invoice);
        $this->assertSame('12.99', (string) $invoice->amount);

        $transfer = DomainTransfer::where('domain_name', 'mytransfer.com')->first();
        $this->assertNotNull($transfer);
        $this->assertSame('in', $transfer->type);
        $this->assertSame('pending', $transfer->status);

        app(InvoicePayment::class)->markPaid($invoice, 'polar', 'ord_transfer_1');

        $transfer->refresh();
        $order = Order::where('domain', 'mytransfer.com')->first();

        $this->assertSame('active', $order->status);
        $this->assertSame('submitted', $transfer->status);
        $this->assertSame('9001', $transfer->registrar_order_id);
        $this->assertSame('transferring', Domain::where('name', 'mytransfer.com')->first()->status);

        $this->get(route('dashboard'))->assertOk()->assertSee('mytransfer.com')->assertSee('Sent to registrar');

        // Staff complete the transfer: the domain becomes active.
        auth()->logout();
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.transfers.index'))->assertOk()->assertSee('mytransfer.com');
        $this->post(route('admin.transfers.status', $transfer), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('active', Domain::where('name', 'mytransfer.com')->first()->status);

        // Customer asks to move the domain out.
        auth()->logout();
        $this->actingAs($user);
        $domain = Domain::where('name', 'mytransfer.com')->first();
        $this->post(route('domains.transfer-out', $domain), ['reason' => 'Moving to another shop'])->assertSessionHasNoErrors();

        $out = DomainTransfer::where('type', 'out')->first();
        $this->assertNotNull($out);
        $this->assertSame('pending', $out->status);
        $this->assertSame('requested', $domain->fresh()->transfer_status);

        // Staff add the transfer code. The customer sees it on the dashboard.
        auth()->logout();
        $this->actingAs($admin);
        $this->post(route('admin.transfers.auth-code', $out), ['auth_code' => 'EPP-OUT-9'])->assertSessionHasNoErrors();
        $this->assertSame('code_ready', $out->fresh()->status);
        $this->assertSame('EPP-OUT-9', $out->fresh()->auth_code);

        auth()->logout();
        $this->actingAs($user);
        $this->get(route('dashboard'))->assertOk()->assertSee('EPP-OUT-9')->assertSee('Transfer code ready');

        auth()->logout();
        $this->actingAs($admin);
        $this->post(route('admin.transfers.status', $out), ['status' => 'completed'])->assertSessionHasNoErrors();
        $this->assertSame('transferred', $domain->fresh()->status);
    }

    public function test_staff_digest_lists_new_work_and_can_be_turned_off(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $support = $this->makeUser(['role' => 'support']);
        $customer = $this->makeUser();

        Ticket::create([
            'user_id' => $customer->id,
            'subject' => 'Mailbox is full',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $invoice = Invoice::create([
            'user_id' => $customer->id,
            'number' => 'INV-DIG-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'due_date' => now()->toDateString(),
        ]);

        Order::create([
            'invoice_id' => $invoice->id,
            'user_id' => $customer->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'digest.test',
            'amount' => 10.00,
            'status' => 'active',
        ]);

        RefundRequest::create([
            'user_id' => $customer->id,
            'invoice_id' => $invoice->id,
            'type' => 'refund',
            'reason' => 'Please refund',
            'status' => 'pending',
        ]);

        $this->artisan('staff:digest')->assertSuccessful();

        Mail::assertSent(StaffDigest::class, function ($mail) use ($admin) {
            return $mail->hasTo($admin->email)
                && count($mail->data['tickets']) === 1
                && count($mail->data['orders']) === 1
                && count($mail->data['refunds']) === 1;
        });
        Mail::assertSent(StaffDigest::class, fn ($mail) => $mail->hasTo($support->email));
        Mail::assertSent(StaffDigest::class, 2);

        // Turned off in Settings: no new email.
        Settings::set('staff_digest', '0');
        $this->artisan('staff:digest')->assertSuccessful();
        Mail::assertSent(StaffDigest::class, 2);
    }

    public function test_authenticator_app_login_uses_totp_and_one_time_backup_codes(): void
    {
        $user = $this->makeUser(['password' => 'secret-pass-1']);

        $this->actingAs($user);
        $this->post(route('profile.totp.start'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post(route('profile.totp.start'), ['current_password' => 'secret-pass-1'])->assertSessionHasNoErrors();

        $secret = $user->fresh()->two_factor_secret;
        $this->assertNotEmpty($secret);
        $this->assertFalse($user->fresh()->hasTotp());

        $code = TwoFactor::currentCode($secret);
        $this->post(route('profile.totp.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertFalse($user->fresh()->hasTotp());

        $this->post(route('profile.totp.confirm'), ['code' => $code])->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertTrue($user->hasTotp());
        $this->assertNotNull($user->two_factor_confirmed_at);

        $backupCodes = session('totp_backup_codes');
        $this->assertIsArray($backupCodes);
        $this->assertCount(8, $backupCodes);

        auth()->logout();

        // Password alone is not enough now: the code step opens, with no email sent.
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])
            ->assertRedirect(route('login.code'));
        $this->assertGuest();
        $this->get(route('login.code'))->assertOk()->assertSee('authenticator app');

        // A wrong code is refused.
        $this->post('/login/code', ['code' => '111111'])->assertSessionHasErrors('code');
        $this->assertGuest();

        // A backup code logs in, and works only one time.
        $this->post('/login/code', ['code' => $backupCodes[0]])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        $this->assertCount(7, $user->fresh()->two_factor_backup_codes);

        auth()->logout();
        $this->post('/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect(route('login.code'));
        $this->post('/login/code', ['code' => $backupCodes[0]])->assertSessionHasErrors('code');
        $this->assertGuest();

        // Turn it off with the password.
        $this->actingAs($user);
        $this->post(route('profile.totp.disable'), ['current_password' => 'secret-pass-1'])->assertSessionHasNoErrors();
        $this->assertFalse($user->fresh()->hasTotp());
        $this->assertNull($user->fresh()->two_factor_secret);
    }

    public function test_customer_can_export_data_and_staff_can_delete_the_account(): void
    {
        $user = $this->makeUser(['name' => 'Jane Secret']);

        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-EXP-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'due_date' => now()->toDateString(),
        ]);

        $this->actingAs($user);

        $export = $this->get(route('profile.export'));
        $export->assertOk();
        $export->assertDownload('onenetly-account-'.$user->id.'.json');
        $this->assertStringContainsString('Jane Secret', $export->streamedContent());
        $this->assertStringContainsString('INV-EXP-1', $export->streamedContent());

        $this->post(route('profile.delete-request'), ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->post(route('profile.delete-request'), ['current_password' => 'password'])->assertSessionHasNoErrors();
        $this->assertNotNull($user->fresh()->deletion_requested_at);

        // The customer can change their mind.
        $this->post(route('profile.delete-cancel'))->assertSessionHasNoErrors();
        $this->assertNull($user->fresh()->deletion_requested_at);

        $this->post(route('profile.delete-request'), ['current_password' => 'password'])->assertSessionHasNoErrors();

        // Support staff cannot delete accounts; an administrator can.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.customers.privacy'))->assertForbidden();

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.customers.privacy'))->assertOk()->assertSee('Jane Secret');

        $this->post(route('admin.customers.anonymize', $user))->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Deleted user', $user->name);
        $this->assertStringEndsWith('@deleted.invalid', $user->email);
        $this->assertNotNull($user->anonymized_at);
        $this->assertNull($user->deletion_requested_at);

        // The invoice stays for the books.
        $this->assertDatabaseHas('invoices', ['id' => $invoice->id, 'user_id' => $user->id]);

        auth()->logout();
        $this->post('/login', ['email' => 'jane@example.test', 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_referral_credit_is_applied_to_the_next_invoice_at_checkout(): void
    {
        $referrer = $this->makeUser();
        $friend = $this->makeUser(['referred_by' => $referrer->id]);

        $friendInvoice = Invoice::create([
            'user_id' => $friend->id,
            'number' => 'INV-FRIEND-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
        ]);

        app(InvoicePayment::class)->markPaid($friendInvoice, 'other', 'test');

        $referrer->refresh();
        $this->assertSame('5.00', (string) $referrer->credit_balance);
        $this->assertDatabaseHas('credit_transactions', ['user_id' => $referrer->id, 'amount' => 5.00, 'type' => 'referral']);
        Mail::assertSent(ReferralRewardMail::class, fn ($mail) => $mail->hasTo($referrer->email) && $mail->amount === 5.0 && $mail->balance === 5.0);

        $plan = $this->makePlan(['price' => 10.00]);

        $this->actingAs($referrer);
        $this->post(route('cart.plans.add', $plan), ['domain' => 'credit.test'])->assertRedirect();

        $this->get(route('cart.index'))->assertOk()->assertSee('Account credit');
        $this->get(route('cart.checkout'))->assertOk()->assertSee('Account credit')->assertSee('$5.00');

        $this->post(route('cart.place'))->assertRedirect();

        $invoice = Invoice::latest('id')->first();
        $this->assertSame('5.00', (string) $invoice->credit_used);
        $this->assertSame('5.00', (string) $invoice->amount);
        $this->assertSame('0.00', (string) $referrer->fresh()->credit_balance);

        $this->assertDatabaseHas('credit_transactions', ['user_id' => $referrer->id, 'type' => 'invoice', 'invoice_id' => $invoice->id, 'amount' => -5.00]);

        $this->get(route('dashboard'))->assertOk()->assertSee('Account credit')->assertSee('Used on invoice');
        $this->get(route('invoices.show', $invoice))->assertOk()->assertSee('Account credit');
    }

    public function test_sent_emails_are_logged_and_listed_for_staff(): void
    {
        $user = $this->makeUser();
        $invoice = Invoice::create([
            'user_id' => $user->id,
            'number' => 'INV-LOG-1',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'paid',
            'paid_at' => now(),
            'due_date' => now()->toDateString(),
        ]);

        Notifier::invoicePaid($invoice);

        $log = EmailLog::latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame('sent', $log->status);
        $this->assertSame($user->email, $log->to_email);
        $this->assertSame('InvoicePaid', $log->mailable);
        $this->assertStringContainsString('INV-LOG-1', (string) $log->subject);
        $this->assertSame(Invoice::class, $log->related_type);
        $this->assertSame($invoice->id, $log->related_id);
        $this->assertStringContainsString('/invoices/'.$invoice->id, (string) $log->relatedUrl());

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.emails.index'))->assertOk()->assertSee('InvoicePaid')->assertSee($user->email);

        $this->get(route('admin.emails.index', ['status' => 'failed']))->assertOk()->assertSee('No emails in this view yet.');

        $this->get(route('admin.emails.index', ['q' => 'nothing-matches-this']))->assertOk()->assertSee('No emails in this view yet.');

        // Support staff can open the email log too.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.emails.index'))->assertOk()->assertSee('InvoicePaid');
    }

    public function test_admin_global_search_finds_every_record_type(): void
    {
        $customer = $this->makeUser(['name' => 'Searchable Sam', 'email' => 'sam.search@example.test']);

        Invoice::create([
            'user_id' => $customer->id,
            'number' => 'INV-SEARCH-7',
            'amount' => 10.00,
            'discount' => 0,
            'status' => 'unpaid',
            'due_date' => now()->toDateString(),
        ]);

        Order::create([
            'user_id' => $customer->id,
            'type' => 'hosting',
            'item_name' => 'Findable plan',
            'domain' => 'findme.test',
            'amount' => 10.00,
            'status' => 'active',
        ]);

        Domain::create([
            'user_id' => $customer->id,
            'name' => 'findme.test',
            'tld' => 'test',
            'status' => 'active',
        ]);

        Ticket::create([
            'user_id' => $customer->id,
            'subject' => 'Broken findme widget',
            'priority' => 'normal',
            'status' => 'open',
        ]);

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.search', ['q' => 'Searchable']))->assertOk()->assertSee('Searchable Sam');
        $this->get(route('admin.search', ['q' => 'INV-SEARCH-7']))->assertOk()->assertSee('INV-SEARCH-7');
        $this->get(route('admin.search', ['q' => 'findme.test']))->assertOk()->assertSee('findme.test')->assertSee('Findable plan');
        $this->get(route('admin.search', ['q' => 'Broken findme']))->assertOk()->assertSee('Broken findme widget');
        $this->get(route('admin.search', ['q' => 'zzz-no-match']))->assertOk()->assertSee('Nothing matches');

        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->get(route('admin.search', ['q' => 'Searchable']))->assertOk()->assertSee('Searchable Sam');

        $this->actingAs($this->makeUser());
        $this->get(route('admin.search', ['q' => 'Searchable']))->assertForbidden();
    }

    public function test_new_pages_open_for_customers_and_staff(): void
    {
        $user = $this->makeUser(['password' => 'secret-pass-1']);

        $this->actingAs($user);
        $this->get(route('domains.transfer.create'))->assertOk()->assertSee('Transfer a domain to OneNetly');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Download my data');

        $this->post(route('profile.totp.start'), ['current_password' => 'secret-pass-1'])->assertSessionHasNoErrors();
        $this->get(route('profile.edit'))->assertOk()->assertSee('Setup key');

        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);
        $this->get(route('admin.settings.index'))->assertOk()->assertSee('Send the daily staff digest email');
        $this->get(route('admin.domains.index'))->assertOk();
        $this->get(route('admin.customers.index'))->assertOk()->assertSee('Delete requests');
        $this->get(route('admin.customers.privacy'))->assertOk();
        $this->get(route('admin.refunds.index'))->assertOk();
        $this->get(route('admin.transfers.index'))->assertOk();
        $this->get(route('admin.emails.index'))->assertOk();
        $this->get(route('admin.search'))->assertOk();
    }

    public function test_auto_renew_notice_goes_out_once_before_the_charge(): void
    {
        $plan = $this->makePlan(['price' => 10.00]);
        $user = $this->makeUser();

        $order = Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'auto.test',
            'amount' => 10.00,
            'status' => 'active',
            'auto_renew' => true,
            'polar_subscription_id' => 'sub_1',
            'renews_at' => now()->addDays(2),
            'meta' => ['billing' => 'monthly'],
        ]);

        // Another service with auto-renew off gets no notice.
        Order::create([
            'user_id' => $user->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => 'Starter hosting',
            'domain' => 'manual.test',
            'amount' => 10.00,
            'status' => 'active',
            'auto_renew' => false,
            'renews_at' => now()->addDay(),
            'meta' => ['billing' => 'monthly'],
        ]);

        $this->artisan('orders:auto-renew-notice')->assertSuccessful();

        Mail::assertSent(AutoRenewNoticeMail::class, 1);
        Mail::assertSent(AutoRenewNoticeMail::class, fn ($mail) => $mail->hasTo($user->email) && $mail->amount === 10.0 && $mail->order->id === $order->id);

        $this->assertNotNull($order->fresh()->auto_renew_noticed_at);

        // The same charge cycle is not announced twice.
        $this->artisan('orders:auto-renew-notice')->assertSuccessful();
        Mail::assertSent(AutoRenewNoticeMail::class, 1);
    }
}
