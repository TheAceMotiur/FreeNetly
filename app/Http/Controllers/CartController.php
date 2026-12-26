<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Coupon;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\ResellerClubClient;
use App\Support\Cart;
use App\Support\Notifier;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CartController extends Controller
{
    public function index(): View
    {
        return view('cart.index', [
            'cart' => Cart::all(),
            'subtotal' => Cart::subtotal(),
            'discount' => Cart::discount(),
            'coupon' => Cart::coupon(),
            'total' => Cart::total(),
        ]);
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
        ], [
            'code.required' => 'Enter a promo code.',
        ]);

        if (Cart::count() === 0) {
            return back()->with('error', 'Your cart is empty.');
        }

        $code = strtoupper(trim($data['code']));
        $coupon = Coupon::where('code', $code)->first();
        $subtotal = Cart::subtotal();

        if (! $coupon) {
            return back()->with('error', 'That promo code is not valid.');
        }

        $problem = $coupon->problem($subtotal);

        if ($problem !== null) {
            return back()->with('error', $problem);
        }

        Cart::setCoupon($coupon->code);

        return back()->with('status', 'Promo code '.$coupon->code.' applied. You save $'.number_format($coupon->discountFor($subtotal), 2).'.');
    }

    public function removeCoupon(): RedirectResponse
    {
        Cart::setCoupon(null);

        return back()->with('status', 'Promo code removed.');
    }

    public function addDomain(Request $request): RedirectResponse
    {
        $tlds = array_keys(config('domains.tlds'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:63', 'regex:'.DomainController::NAME_PATTERN],
            'tld' => ['required', 'string', Rule::in($tlds)],
        ], [
            'name.regex' => 'Use only letters, numbers and hyphens for the domain name.',
        ]);

        $full = $data['name'].'.'.$data['tld'];

        if (Domain::where('name', $full)->exists()) {
            return back()->with('error', $full.' is already taken. Try another name.');
        }

        $price = (float) config('domains.tlds.'.$data['tld'].'.price');
        $years = (int) config('domains.registration_years', 1);

        Cart::addDomain($data['name'], $data['tld'], $price, $years);

        return back()->with('status', $full.' is added to your cart.');
    }

    public function removeDomain(string $full): RedirectResponse
    {
        Cart::removeDomain($full);

        return back()->with('status', $full.' is removed from your cart.');
    }

    public function addPlan(Request $request, HostingPlan $plan): RedirectResponse
    {
        abort_unless($plan->is_active, 404);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i'],
        ], [
            'domain.required' => 'Enter the domain for this hosting plan, for example yourname.com.',
            'domain.regex' => 'Enter a domain like yourname.com (letters, numbers and hyphens only).',
        ]);

        $domain = strtolower(preg_replace('/^www\./i', '', trim($data['domain'])) ?? trim($data['domain']));

        Cart::addPlan($plan->id, $plan->name, $domain, (float) $plan->price);

        return back()->with('status', $plan->name.' hosting for '.$domain.' is added to your cart.');
    }

    public function removePlan(int $index): RedirectResponse
    {
        Cart::removePlan($index);

        return back()->with('status', 'The hosting plan is removed from your cart.');
    }

    public function checkout(): View|RedirectResponse
    {
        $cart = Cart::all();

        if (empty($cart['domains']) && empty($cart['plans'])) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        return view('cart.checkout', [
            'cart' => $cart,
            'subtotal' => Cart::subtotal(),
            'discount' => Cart::discount(),
            'coupon' => Cart::coupon(),
            'total' => Cart::total(),
            'needsContact' => ! empty($cart['domains']),
            'years' => (int) config('domains.registration_years', 1),
        ]);
    }

    public function place(Request $request, ResellerClubClient $registrar): RedirectResponse
    {
        $cart = Cart::all();

        if (empty($cart['domains']) && empty($cart['plans'])) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $needsContact = ! empty($cart['domains']);

        $rules = [
            'contact_name' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'max:100'],
            'contact_email' => [Rule::requiredIf($needsContact), 'nullable', 'email', 'max:190'],
            'contact_company' => ['nullable', 'string', 'max:100'],
            'contact_address' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'max:64'],
            'contact_city' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'max:64'],
            'contact_state' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'max:64'],
            'contact_postal_code' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'max:16'],
            'contact_country' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'regex:/^[A-Za-z]{2}$/'],
            'contact_phone_cc' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'regex:/^[0-9]{1,3}$/'],
            'contact_phone' => [Rule::requiredIf($needsContact), 'nullable', 'string', 'regex:/^[0-9]{5,15}$/'],
        ];

        $data = $request->validate($rules, [
            'contact_country.regex' => 'Use the two-letter country code, for example US or GB.',
            'contact_phone_cc.regex' => 'Use digits only for the country code, for example 1 or 44.',
            'contact_phone.regex' => 'Use digits only for the phone number.',
        ]);

        $tldConfig = config('domains.tlds');

        // Rebuild the lines from fresh prices. Never trust the session for money.
        $domainLines = [];

        foreach ($cart['domains'] as $item) {
            $tld = $item['tld'];

            if (! isset($tldConfig[$tld])) {
                return back()->with('error', $item['full'].' is no longer for sale. Remove it from your cart.');
            }

            $full = $item['name'].'.'.$tld;

            if (Domain::where('name', $full)->exists()) {
                return back()->withInput()->with('error', $full.' is already taken. Remove it from your cart.');
            }

            $price = (float) $tldConfig[$tld]['price'];
            $years = (int) config('domains.registration_years', 1);

            $domainLines[] = ['name' => $item['name'], 'tld' => $tld, 'full' => $full, 'price' => $price, 'years' => $years];
        }

        $planLines = [];

        foreach ($cart['plans'] as $item) {
            $plan = HostingPlan::find($item['plan_id']);

            if (! $plan || ! $plan->is_active) {
                return back()->withInput()->with('error', 'A hosting plan in your cart is no longer available. Remove it and try again.');
            }

            $planLines[] = ['plan' => $plan, 'domain' => $item['domain']];
        }

        // Live registrar check when it is configured. On API errors, fall back to our own records.
        if ($domainLines && $registrar->configured()) {
            try {
                $names = array_values(array_unique(array_column($domainLines, 'name')));
                $tlds = array_values(array_unique(array_column($domainLines, 'tld')));
                $statuses = $registrar->availability($names, $tlds);

                foreach ($domainLines as $line) {
                    if (($statuses[$line['full']] ?? 'unknown') !== 'available') {
                        return back()->withInput()->with('error', $line['full'].' is not available at the registrar. Remove it from your cart.');
                    }
                }
            } catch (IntegrationException) {
                // Registrar is down or not set up. Continue with local checks only.
            }
        }

        $contact = [
            'name' => $data['contact_name'] ?? '',
            'email' => $data['contact_email'] ?? '',
            'company' => $data['contact_company'] ?? '',
            'address_line_1' => $data['contact_address'] ?? '',
            'city' => $data['contact_city'] ?? '',
            'state' => $data['contact_state'] ?? '',
            'postal_code' => $data['contact_postal_code'] ?? '',
            'country' => strtoupper((string) ($data['contact_country'] ?? '')),
            'phone_cc' => $data['contact_phone_cc'] ?? '',
            'phone' => $data['contact_phone'] ?? '',
        ];

        $couponCode = Cart::couponCode();

        try {
            $result = DB::transaction(function () use ($request, $domainLines, $planLines, $contact, $couponCode) {
                $total = 0.0;

                foreach ($domainLines as $line) {
                    $total += $line['price'] * $line['years'];
                }

                foreach ($planLines as $line) {
                    $total += (float) $line['plan']->price;
                }

                $total = round($total, 2);

                // Rebuild the promo code from the database. Never trust the session for money.
                $coupon = null;

                if ($couponCode !== null) {
                    $candidate = Coupon::where('code', $couponCode)->lockForUpdate()->first();

                    if ($candidate && $candidate->problem($total) === null) {
                        $coupon = $candidate;
                    }
                }

                $discount = $coupon ? $coupon->discountFor($total) : 0.0;

                $invoice = Invoice::create([
                    'user_id' => $request->user()->id,
                    'number' => 'TMP-'.Str::uuid(),
                    'amount' => round($total - $discount, 2),
                    'discount' => $discount,
                    'coupon_code' => $coupon?->code,
                    'status' => 'unpaid',
                    'due_date' => now()->addDays(7)->toDateString(),
                ]);

                if ($coupon && $discount > 0) {
                    $coupon->increment('used_count');
                }

                $invoice->update([
                    'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
                ]);

                $orders = [];

                foreach ($domainLines as $line) {
                    if (Domain::where('name', $line['full'])->lockForUpdate()->exists()) {
                        throw new UniqueConstraintViolationException('domains', 'name', $line['full']);
                    }

                    $order = Order::create([
                        'invoice_id' => $invoice->id,
                        'user_id' => $request->user()->id,
                        'type' => 'domain',
                        'item_name' => $line['full'],
                        'domain' => $line['full'],
                        'amount' => $line['price'] * $line['years'],
                        'status' => 'pending',
                        'meta' => [
                            'name' => $line['name'],
                            'tld' => $line['tld'],
                            'years' => $line['years'],
                            'contact' => $contact,
                        ],
                    ]);

                    Domain::create([
                        'user_id' => $request->user()->id,
                        'order_id' => $order->id,
                        'name' => $line['full'],
                        'tld' => $line['tld'],
                        'status' => 'pending',
                    ]);

                    $orders[] = $order;
                }

                foreach ($planLines as $line) {
                    $plan = $line['plan'];
                    $amount = (float) $plan->price;

                    $orders[] = Order::create([
                        'invoice_id' => $invoice->id,
                        'user_id' => $request->user()->id,
                        'hosting_plan_id' => $plan->id,
                        'type' => 'hosting',
                        'item_name' => $plan->name.' hosting',
                        'domain' => $line['domain'],
                        'amount' => $amount,
                        'status' => 'pending',
                        'meta' => ['billing' => 'monthly'],
                    ]);
                }

                return [$invoice, $orders];
            });
        } catch (UniqueConstraintViolationException $exception) {
            return back()->withInput()->with('error', 'A domain in your cart was just taken. Remove it from your cart and try again.');
        }

        [$invoice, $orders] = $result;

        Cart::clear();

        foreach ($orders as $order) {
            $order->load('user');
            Notifier::orderPlaced($order, $invoice);
        }

        return redirect()->route('invoices.show', $invoice)
            ->with('status', 'Your order is placed. Invoice '.$invoice->number.' is ready and waits for payment.');
    }
}
