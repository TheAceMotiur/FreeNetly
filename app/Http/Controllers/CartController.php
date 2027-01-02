<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\AbandonedCart;
use App\Models\Addon;
use App\Models\Coupon;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\User;
use App\Services\InvoicePayment;
use App\Services\NameSiloClient;
use App\Services\PolarClient;
use App\Support\Cart;
use App\Support\DomainPricing;
use App\Support\Credit;
use App\Support\Notifier;
use App\Support\Promo;
use App\Support\Tax;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class CartController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $promoCode = strtoupper(trim((string) $request->query('promo', '')));

        if ($promoCode !== '') {
            try {
                $coupon = Cart::applyCoupon($promoCode);
            } catch (ValidationException $exception) {
                return redirect()->route('cart.index')->with('error', $exception->validator->errors()->first('code'));
            }

            return redirect()->route('cart.index')
                ->with('status', 'Promo code '.$coupon->code.' is applied. You save $'.number_format(Cart::discount(), 2).'.');
        }

        $notice = Cart::couponNotice();

        if ($notice !== null) {
            session()->now('error', $notice);
        }

        $credit = $request->user() ? Credit::balance($request->user()) : 0.0;
        $total = Cart::total();

        return view('cart.index', [
            'cart' => Cart::all(),
            'subtotal' => Cart::subtotal(),
            'discount' => Cart::discount(),
            'tax' => Cart::tax(),
            'taxLabel' => Tax::label(),
            'taxRate' => Tax::rate(),
            'coupon' => Cart::coupon(),
            'total' => $total,
            'credit' => $credit,
            'creditUse' => round(min($credit, $total), 2),
            'payable' => round(max(0.0, $total - min($credit, $total)), 2),
        ]);
    }

    /**
     * Save the cart with an email address so the customer gets one follow-up
     * email with a link that brings the cart back on any device.
     */
    public function saveEmail(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'email' => ['required', 'string', 'email', 'max:190'],
        ], [
            'email.required' => 'Enter your email address first.',
        ]);

        $cart = Cart::all();

        if (empty($cart['domains']) && empty($cart['plans']) && empty($cart['addons'])) {
            return back()->with('error', 'Add an item to your cart first.');
        }

        Cart::saveAbandoned($data['email']);

        return back()->with('status', 'We saved your cart. We will send one email with a link to bring it back on any device.');
    }

    /**
     * Restore a saved cart from the signed link in the follow-up email.
     */
    public function restore(Request $request, string $token): RedirectResponse
    {
        $saved = AbandonedCart::where('token', $token)->first();

        abort_unless($saved !== null, 404);

        Cart::restore(is_array($saved->cart) ? $saved->cart : [], $saved->coupon_code);

        if ($saved->restored_at === null) {
            $saved->forceFill(['restored_at' => now()])->save();
        }

        return redirect()->route('cart.index')->with('status', 'Your saved cart is back. Check the items and go to checkout.');
    }

    public function addDomain(Request $request): RedirectResponse
    {
        $tlds = array_keys(DomainPricing::all());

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

        $price = DomainPricing::registrationPrice($data['tld']);

        if ($price === null) {
            return back()->with('error', 'This extension is not for sale right now.');
        }

        $years = (int) config('domains.registration_years', 1);

        if (! Cart::addDomain($data['name'], $data['tld'], $price, $years)) {
            return back()->with('status', $full.' is already in your cart.');
        }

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
            'addons' => ['nullable', 'array'],
            'addons.*' => ['integer'],
        ], [
            'domain.required' => 'Enter the domain for this hosting plan, for example yourname.com.',
            'domain.regex' => 'Enter a domain like yourname.com (letters, numbers and hyphens only).',
        ]);

        $domain = strtolower(preg_replace('/^www\./i', '', trim($data['domain'])) ?? trim($data['domain']));

        $added = Cart::addPlan($plan->id, $plan->name, $domain, (float) $plan->price);
        $addonIds = array_values(array_unique(array_map('intval', (array) ($data['addons'] ?? []))));
        $extras = 0;

        if ($addonIds !== []) {
            foreach (Addon::active()->whereIn('id', $addonIds)->get() as $addon) {
                if (Cart::addAddon($addon->id, $addon->name, (float) $addon->price)) {
                    $extras++;
                }
            }
        }

        $extraNote = $extras > 0 ? ' '.$extras.' extra'.($extras === 1 ? '' : 's').' added.' : '';

        if (! $added) {
            return back()->with('status', $plan->name.' hosting for '.$domain.' is already in your cart.'.$extraNote);
        }

        return back()->with('status', $plan->name.' hosting for '.$domain.' is added to your cart.'.$extraNote);
    }

    public function removeAddon(int $addonId): RedirectResponse
    {
        Cart::removeAddon($addonId);

        return back()->with('status', 'The extra is removed from your cart.');
    }

    public function removePlan(int $index): RedirectResponse
    {
        Cart::removePlan($index);

        return back()->with('status', 'The hosting plan is removed from your cart.');
    }

    public function applyCoupon(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:64'],
        ], [
            'code.required' => 'Enter a promo code.',
        ]);

        try {
            $coupon = Cart::applyCoupon($data['code']);
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        return back()->with('status', 'Promo code '.$coupon->code.' is applied. You save $'.number_format(Cart::discount(), 2).'.');
    }

    public function removeCoupon(): RedirectResponse
    {
        Cart::removeCoupon();

        return back()->with('status', 'The promo code is removed from your cart.');
    }

    public function checkout(Request $request): View|RedirectResponse
    {
        $cart = Cart::all();

        if (empty($cart['domains']) && empty($cart['plans']) && empty($cart['addons'])) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        $notice = Cart::couponNotice();

        if ($notice !== null) {
            session()->now('error', $notice);
        }

        $credit = $request->user() ? Credit::balance($request->user()) : 0.0;
        $total = Cart::total();

        return view('cart.checkout', [
            'cart' => $cart,
            'subtotal' => Cart::subtotal(),
            'discount' => Cart::discount(),
            'tax' => Cart::tax(),
            'taxLabel' => Tax::label(),
            'taxRate' => Tax::rate(),
            'coupon' => Cart::coupon(),
            'total' => $total,
            'credit' => $credit,
            'creditUse' => round(min($credit, $total), 2),
            'payable' => round(max(0.0, $total - min($credit, $total)), 2),
            'needsContact' => ! empty($cart['domains']),
            'years' => (int) config('domains.registration_years', 1),
            'guest' => $request->user() === null,
        ]);
    }

    public function place(Request $request, NameSiloClient $registrar, InvoicePayment $payments, PolarClient $polar): RedirectResponse
    {
        $cart = Cart::all();

        if (empty($cart['domains']) && empty($cart['plans']) && empty($cart['addons'])) {
            return redirect()->route('cart.index')->with('error', 'Your cart is empty.');
        }

        // Accounts created at registration need a verified email before the next order.
        if ($request->user() && method_exists($request->user(), 'hasVerifiedEmail') && ! $request->user()->hasVerifiedEmail()) {
            return redirect()->route('verification.notice')
                ->with('status', 'Verify your email address before you place an order.');
        }

        $needsContact = ! empty($cart['domains']);
        $guest = $request->user() === null;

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

        if ($guest) {
            $rules['name'] = ['required', 'string', 'max:255'];
            $rules['email'] = ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'];
            $rules['password'] = ['required', 'confirmed', Password::defaults()];
        }

        $data = $request->validate($rules, [
            'contact_country.regex' => 'Use the two-letter country code, for example US or GB.',
            'contact_phone_cc.regex' => 'Use digits only for the country code, for example 1 or 44.',
            'contact_phone.regex' => 'Use digits only for the phone number.',
            'email.unique' => 'This email already has an account. Log in to finish this order.',
        ]);

        $tldConfig = DomainPricing::all();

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

        $addonLines = [];

        foreach ($cart['addons'] as $item) {
            $addon = Addon::find((int) ($item['addon_id'] ?? 0));

            if (! $addon || ! $addon->is_active) {
                return back()->withInput()->with('error', 'An extra in your cart is no longer available. Remove it and try again.');
            }

            $addonLines[] = $addon;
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

        // Rebuild the subtotal from fresh prices and check the saved promo code again.
        $subtotal = 0.0;

        foreach ($domainLines as $line) {
            $subtotal += $line['price'] * $line['years'];
        }

        foreach ($planLines as $line) {
            $subtotal += (float) $line['plan']->price;
        }

        foreach ($addonLines as $addon) {
            $subtotal += (float) $addon->price;
        }

        $subtotal = round($subtotal, 2);

        $savedCouponCode = Cart::couponCode();
        $promo = null;

        if ($savedCouponCode !== null) {
            try {
                $promo = Promo::find($savedCouponCode, fresh: true);
            } catch (IntegrationException) {
                return back()->withInput()->with('error', 'Polar could not be reached to check the promo code. Try again.');
            }

            if (! $promo || ! $promo->isValidFor($subtotal, $promo ? $this->eligibleFromLines($promo, $planLines) : 0.0)) {
                Cart::removeCoupon();

                return back()->withInput()->with('error', 'The promo code '.$savedCouponCode.' is no longer valid. Check the new total and place the order again.');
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

        $guestAccount = null;

        try {
            $result = DB::transaction(function () use ($request, $domainLines, $planLines, $addonLines, $contact, $promo, $data, &$guestAccount) {
                $user = $request->user();

                if (! $user) {
                    // Guest checkout: create the account in the same step.
                    $user = User::create([
                        'name' => $data['name'],
                        'email' => $data['email'],
                        'password' => $data['password'],
                        'role' => 'customer',
                    ]);
                    $guestAccount = $user;
                }

                $total = 0.0;

                foreach ($domainLines as $line) {
                    $total += $line['price'] * $line['years'];
                }

                foreach ($planLines as $line) {
                    $total += (float) $line['plan']->price;
                }

                foreach ($addonLines as $addon) {
                    $total += (float) $addon->price;
                }

                $total = round($total, 2);

                $discount = 0.0;
                $couponCode = null;

                if ($promo !== null) {
                    $eligible = $this->eligibleFromLines($promo, $planLines);

                    if ($promo->source === 'local') {
                        // Lock the coupon row so two orders cannot use the last use at once.
                        $locked = Coupon::whereKey($promo->localId)->lockForUpdate()->first();

                        if (! $locked || ! $locked->isValidFor($total)) {
                            throw ValidationException::withMessages(['code' => 'The promo code is no longer valid. Check the new total and place the order again.']);
                        }

                        $discount = $locked->discountFor($total);
                        $couponCode = $locked->code;
                        $locked->increment('used_count');
                    } else {
                        // Polar keeps the use count. Check it again right before we save the order.
                        if (! $promo->isValidFor($total, $eligible)) {
                            throw ValidationException::withMessages(['code' => 'The promo code is no longer valid. Check the new total and place the order again.']);
                        }

                        $discount = $promo->discountFor($promo->restricted ? $eligible : $total);
                        $couponCode = $promo->code;
                    }
                }

                // Tax is charged on the price after the discount.
                $tax = Tax::on(round($total - $discount, 2));
                $amount = round($total - $discount + $tax, 2);

                // Account credit comes off the invoice total. Lock the user row so
                // two checkouts cannot spend the same credit twice.
                $lockedUser = User::whereKey($user->id)->lockForUpdate()->first();
                $creditUsed = $lockedUser ? round(min(Credit::balance($lockedUser), $amount), 2) : 0.0;
                $amount = round($amount - $creditUsed, 2);

                $invoice = Invoice::create([
                    'user_id' => $user->id,
                    'number' => 'TMP-'.Str::uuid(),
                    'amount' => $amount,
                    'discount' => $discount,
                    'credit_used' => $creditUsed,
                    'coupon_code' => $couponCode,
                    'tax_rate' => Tax::rate(),
                    'tax_amount' => $tax,
                    'tax_label' => Tax::label(),
                    'status' => 'unpaid',
                    'due_date' => now()->addDays(7)->toDateString(),
                ]);

                $invoice->update([
                    'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
                ]);

                if ($creditUsed > 0 && $lockedUser) {
                    Credit::useLocked($lockedUser, $creditUsed, $invoice);
                }

                $orders = [];

                foreach ($domainLines as $line) {
                    if (Domain::where('name', $line['full'])->lockForUpdate()->exists()) {
                        throw new UniqueConstraintViolationException('domains', 'name', $line['full']);
                    }

                    $order = Order::create([
                        'invoice_id' => $invoice->id,
                        'user_id' => $user->id,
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
                        'user_id' => $user->id,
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
                        'user_id' => $user->id,
                        'hosting_plan_id' => $plan->id,
                        'type' => 'hosting',
                        'item_name' => $plan->name.' hosting',
                        'domain' => $line['domain'],
                        'amount' => $amount,
                        'status' => 'pending',
                        'meta' => ['billing' => 'monthly'],
                    ]);
                }

                foreach ($addonLines as $addon) {
                    $orders[] = Order::create([
                        'invoice_id' => $invoice->id,
                        'user_id' => $user->id,
                        'type' => 'addon',
                        'item_name' => $addon->name,
                        'amount' => (float) $addon->price,
                        'status' => 'pending',
                        'meta' => ['addon_id' => $addon->id],
                    ]);
                }

                return [$invoice, $orders];
            });
        } catch (UniqueConstraintViolationException $exception) {
            return back()->withInput()->with('error', 'A domain in your cart was just taken. Remove it from your cart and try again.');
        } catch (ValidationException $exception) {
            Cart::removeCoupon();

            return back()->withInput()->with('error', $exception->validator->errors()->first('code') ?: 'The promo code is no longer valid. Check the new total and place the order again.');
        }

        [$invoice, $orders] = $result;

        if ($guestAccount) {
            Auth::login($guestAccount, true);
            $request->session()->regenerate();

            try {
                // Sends the verification link for the new account.
                event(new Registered($guestAccount));
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        Cart::clear();

        // Link this order back to the saved cart, when there is one.
        $cartToken = session('cart_token');

        if (is_string($cartToken) && $cartToken !== '') {
            AbandonedCart::where('token', $cartToken)->whereNull('converted_at')->update(['converted_at' => now()]);
        }

        $accountNote = $guestAccount ? ' Your account is created and logged in. We sent a verification link to '.$guestAccount->email.'.' : '';

        if ((float) $invoice->amount <= 0) {
            $cover = (float) $invoice->credit_used > 0 ? 'Your account credit' : 'The promo code';
            $payments->markPaid($invoice, (float) $invoice->credit_used > 0 ? 'credit' : 'other', 'Promo code '.($invoice->coupon_code ?? ''));
            $waiting = $invoice->orders()->where('status', 'pending')->count() > 0;
            $status = 'Your order is placed. '.$cover.' covered the full amount, so invoice '.$invoice->number.' is paid.'.$accountNote;

            if ($waiting) {
                $status .= ' We are still setting up your service. Our team will finish it and contact you if anything is needed.';
            }

            return redirect()->route('invoices.show', $invoice->refresh())
                ->with('status', $status);
        }

        foreach ($orders as $order) {
            $order->load('user');
            Notifier::orderPlaced($order, $invoice);
        }

        $ready = 'Your order is placed. Invoice '.$invoice->number.' is ready and waits for payment.'.$accountNote;

        // Send the customer straight to Polar card checkout when it can pay.
        if ($polar->configured() && $polar->productIdFor($invoice) !== null) {
            try {
                $url = $polar->createCheckoutUrl(
                    $invoice,
                    route('invoices.show', $invoice).'?checkout_id={CHECKOUT_ID}',
                    route('invoices.show', $invoice),
                );

                return redirect()->away($url);
            } catch (IntegrationException $exception) {
                return redirect()->route('invoices.show', $invoice)
                    ->with('status', $ready)
                    ->with('error', 'Polar could not start the card payment. '.$exception->getMessage().' Use the Pay with Polar button on the invoice to try again.');
            }
        }

        return redirect()->route('invoices.show', $invoice)->with('status', $ready);
    }

    /**
     * Sum of plan lines that a product-limited promo code can discount.
     *
     * @param  list<array{plan: HostingPlan, domain: string}>  $planLines
     */
    private function eligibleFromLines(Promo $promo, array $planLines): float
    {
        if (! $promo->restricted) {
            return 0.0;
        }

        $eligible = 0.0;

        foreach ($planLines as $line) {
            $productId = trim((string) ($line['plan']->polar_product_id ?? ''));

            if ($productId !== '' && in_array($productId, $promo->productIds, true)) {
                $eligible += (float) $line['plan']->price;
            }
        }

        return round($eligible, 2);
    }
}
