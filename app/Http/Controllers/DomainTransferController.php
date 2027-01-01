<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\DomainTransfer;
use App\Models\Invoice;
use App\Models\Order;
use App\Support\Activity;
use App\Support\DomainPricing;
use App\Support\Notifier;
use App\Support\Tax;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Domain transfers: move a domain in from another registrar (paid order, the
 * registrar is called when the invoice is paid) and ask to move a domain out
 * (staff add the transfer code for the customer).
 */
class DomainTransferController extends Controller
{
    public function create(Request $request): View
    {
        return view('domains.transfer', [
            'tlds' => DomainPricing::all(),
            'years' => 1,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $tlds = array_keys(DomainPricing::all());

        $data = $request->validate([
            'name' => ['required', 'string', 'max:63', 'regex:'.DomainController::NAME_PATTERN],
            'tld' => ['required', 'string', Rule::in($tlds)],
            'auth_code' => ['nullable', 'string', 'max:100'],
            'contact_name' => ['required', 'string', 'max:100'],
            'contact_email' => ['required', 'email', 'max:190'],
            'contact_company' => ['nullable', 'string', 'max:100'],
            'contact_address' => ['required', 'string', 'max:64'],
            'contact_city' => ['required', 'string', 'max:64'],
            'contact_state' => ['required', 'string', 'max:64'],
            'contact_postal_code' => ['required', 'string', 'max:16'],
            'contact_country' => ['required', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'contact_phone_cc' => ['required', 'string', 'regex:/^[0-9]{1,3}$/'],
            'contact_phone' => ['required', 'string', 'regex:/^[0-9]{5,15}$/'],
        ], [
            'name.regex' => 'Use only letters, numbers and hyphens for the domain name.',
            'contact_country.regex' => 'Use the two-letter country code, for example US or GB.',
            'contact_phone_cc.regex' => 'Use digits only for the country code, for example 1 or 44.',
            'contact_phone.regex' => 'Use digits only for the phone number.',
        ]);

        $full = strtolower($data['name'].'.'.$data['tld']);

        if (Domain::where('name', $full)->exists()) {
            return back()->withInput()->withErrors([
                'name' => $full.' is already registered or reserved with FreeNetly. You do not need to transfer it in.',
            ]);
        }

        $open = DomainTransfer::where('domain_name', $full)
            ->where('type', 'in')
            ->whereIn('status', ['pending', 'submitted', 'in_progress'])
            ->exists();

        if ($open) {
            return back()->withInput()->withErrors([
                'name' => 'A transfer for '.$full.' is already in progress.',
            ]);
        }

        $pricing = DomainPricing::all()[$data['tld']] ?? null;

        if ($pricing === null) {
            return back()->withInput()->withErrors(['tld' => 'This extension is not for sale right now.']);
        }

        $price = (float) ($pricing['transfer_price'] ?? $pricing['price']);
        $years = 1;
        $tax = Tax::on($price);

        $contact = [
            'name' => $data['contact_name'],
            'email' => $data['contact_email'],
            'company' => $data['contact_company'] ?? '',
            'address_line_1' => $data['contact_address'],
            'city' => $data['contact_city'],
            'state' => $data['contact_state'],
            'postal_code' => $data['contact_postal_code'],
            'country' => strtoupper($data['contact_country']),
            'phone_cc' => $data['contact_phone_cc'],
            'phone' => $data['contact_phone'],
        ];

        $authCode = trim((string) ($data['auth_code'] ?? ''));

        [$invoice, $order] = DB::transaction(function () use ($request, $data, $full, $price, $years, $tax, $contact, $authCode) {
            $invoice = Invoice::create([
                'user_id' => $request->user()->id,
                'number' => 'TMP-'.Str::uuid(),
                'amount' => round($price + $tax, 2),
                'discount' => 0,
                'tax_rate' => Tax::rate(),
                'tax_amount' => $tax,
                'tax_label' => Tax::label(),
                'status' => 'unpaid',
                'due_date' => now()->addDays(7)->toDateString(),
            ]);

            $invoice->update([
                'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
            ]);

            $order = Order::create([
                'invoice_id' => $invoice->id,
                'user_id' => $request->user()->id,
                'type' => 'domain',
                'item_name' => $full.' transfer',
                'domain' => $full,
                'amount' => $price,
                'status' => 'pending',
                'meta' => [
                    'name' => $data['name'],
                    'tld' => $data['tld'],
                    'years' => $years,
                    'contact' => $contact,
                    'transfer' => true,
                    'auth_code' => $authCode !== '' ? $authCode : null,
                ],
            ]);

            $domain = Domain::create([
                'user_id' => $request->user()->id,
                'order_id' => $order->id,
                'name' => $full,
                'tld' => $data['tld'],
                'status' => 'transferring',
                'transfer_status' => 'requested',
                'transfer_requested_at' => now(),
            ]);

            DomainTransfer::create([
                'user_id' => $request->user()->id,
                'domain_id' => $domain->id,
                'order_id' => $order->id,
                'type' => 'in',
                'domain_name' => $full,
                'auth_code' => $authCode !== '' ? $authCode : null,
                'status' => 'pending',
                'requested_at' => now(),
            ]);

            return [$invoice, $order];
        });

        $order->load('user');
        Notifier::orderPlaced($order, $invoice);

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Transfer invoice '.$invoice->number.' is ready and waits for payment. The transfer starts when you pay.');
    }

    /**
     * Ask to move a domain that FreeNetly manages to another registrar.
     */
    public function requestOut(Request $request, Domain $domain): RedirectResponse
    {
        abort_unless($domain->user_id === $request->user()->id, 403);

        if ($domain->status !== 'active') {
            return back()->with('error', 'Only active domains can be transferred out.');
        }

        $open = DomainTransfer::where('domain_id', $domain->id)
            ->where('type', 'out')
            ->whereIn('status', ['pending', 'code_ready'])
            ->exists();

        if ($open) {
            return back()->with('status', 'A transfer out request for '.$domain->name.' already exists. Check the transfer status on your dashboard.');
        }

        $data = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        DomainTransfer::create([
            'user_id' => $request->user()->id,
            'domain_id' => $domain->id,
            'type' => 'out',
            'domain_name' => $domain->name,
            'status' => 'pending',
            'message' => trim((string) ($data['reason'] ?? '')) ?: null,
            'requested_at' => now(),
        ]);

        $domain->update([
            'transfer_status' => 'requested',
            'transfer_requested_at' => now(),
        ]);

        Activity::log('domain.transfer_out_requested', 'Transfer out requested for '.$domain->name.'.', [
            'domain_id' => $domain->id,
        ]);

        return back()->with('status', 'Transfer out request sent for '.$domain->name.'. Our team adds the transfer code to your dashboard soon. You also need to unlock the domain and approve the transfer at your new registrar.');
    }

    /**
     * Withdraw an open transfer out request.
     */
    public function cancel(Request $request, DomainTransfer $transfer): RedirectResponse
    {
        abort_unless($transfer->user_id === $request->user()->id, 403);

        if (! in_array($transfer->status, ['pending', 'code_ready'], true) || $transfer->type !== 'out') {
            return back()->with('error', 'This transfer can no longer be cancelled here.');
        }

        $transfer->update(['status' => 'cancelled', 'completed_at' => now()]);

        $domain = $transfer->domain;

        if ($domain && $domain->transfer_status === 'requested') {
            $domain->update(['transfer_status' => null, 'transfer_requested_at' => null]);
        }

        return back()->with('status', 'The transfer out request for '.$transfer->domain_name.' is cancelled.');
    }
}
