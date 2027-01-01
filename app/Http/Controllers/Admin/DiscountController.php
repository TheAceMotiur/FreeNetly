<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\HostingPlan;
use App\Services\PolarClient;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Promo codes are Polar discounts. This page lists, creates, edits, pauses
 * and deletes them through the Polar API. The same codes work in the FreeNetly
 * cart and on the Polar checkout page.
 */
class DiscountController extends Controller
{
    public function index(Request $request, PolarClient $polar): View
    {
        $discounts = [];
        $error = null;

        if ($polar->configured()) {
            try {
                $discounts = array_map([$this, 'normalize'], $polar->listDiscounts());
            } catch (IntegrationException $exception) {
                $error = $exception->getMessage();
            }
        }

        $allCount = count($discounts);
        $activeCount = count(array_filter($discounts, fn ($discount) => $discount['active']));
        $totalUses = (int) collect($discounts)->sum('redemptions');

        $q = trim((string) $request->query('q', ''));
        $status = in_array($request->query('status'), ['active', 'paused'], true) ? (string) $request->query('status') : null;

        if ($q !== '' || $status !== null) {
            $discounts = array_values(array_filter($discounts, function ($discount) use ($q, $status) {
                if ($status === 'active' && ! $discount['active']) {
                    return false;
                }

                if ($status === 'paused' && $discount['active']) {
                    return false;
                }

                if ($q !== '') {
                    return mb_stripos($discount['code'], $q) !== false || mb_stripos($discount['name'], $q) !== false;
                }

                return true;
            }));
        }

        return view('admin.discounts.index', [
            'configured' => $polar->configured(),
            'environment' => $polar->environment(),
            'discounts' => $discounts,
            'allCount' => $allCount,
            'activeCount' => $activeCount,
            'totalUses' => $totalUses,
            'q' => $q,
            'status' => $status,
            'error' => $error,
            'localCoupons' => Coupon::orderByDesc('id')->get(),
            'plans' => $this->linkedPlans(),
        ]);
    }

    public function edit(string $discount, PolarClient $polar): View|RedirectResponse
    {
        try {
            $raw = $polar->getDiscount($discount);
        } catch (IntegrationException $exception) {
            return redirect()->route('admin.discounts.index')->with('error', $exception->getMessage());
        }

        return view('admin.discounts.edit', [
            'environment' => $polar->environment(),
            'discount' => $this->normalize($raw),
            'plans' => $this->linkedPlans(),
        ]);
    }

    /**
     * Hosting plans that can be picked for a product-limited promo code.
     */
    private function linkedPlans()
    {
        return HostingPlan::whereNotNull('polar_product_id')
            ->where('polar_product_id', '!=', '')
            ->ordered()
            ->get();
    }

    public function store(Request $request, PolarClient $polar): RedirectResponse
    {
        $data = $this->validateDetails($request, true);

        try {
            $polar->createDiscount($this->payload($data, true));
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'Polar could not create the promo code. '.$exception->getMessage());
        }

        $name = trim((string) ($data['name'] ?? '')) !== '' ? trim((string) $data['name']) : $data['code'];

        Activity::log('discount.created', 'Created Polar promo code '.$data['code'], ['code' => $data['code']], [
            'code' => ['old' => '', 'new' => $data['code']],
            'name' => ['old' => '', 'new' => $name],
            'type' => ['old' => '', 'new' => $data['type']],
            'value' => ['old' => '', 'new' => (string) $data['value']],
        ]);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Promo code '.$data['code'].' is created in Polar. Customers can use it in the cart and on the Polar checkout page.');
    }

    /**
     * Quick pause or activate from the list.
     */
    public function update(Request $request, string $discount, PolarClient $polar): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $active = (bool) $data['active'];

        try {
            $polar->updateDiscount($discount, [
                'ends_at' => $active ? null : now()->toIso8601String(),
            ]);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Polar could not update the promo code. '.$exception->getMessage());
        }

        Activity::log('discount.updated', 'Polar promo code is now '.($active ? 'active' : 'paused').'.', ['discount_id' => $discount], [
            'active' => ['old' => $active ? 'paused' : 'active', 'new' => $active ? 'active' : 'paused'],
        ]);

        return back()->with('status', 'Promo code is now '.($active ? 'active' : 'paused').' in Polar.');
    }

    /**
     * Save the edit form: name, code, value, dates and limits.
     * Polar does not let a discount change its type, so the type is kept.
     */
    public function updateDetails(Request $request, string $discount, PolarClient $polar): RedirectResponse
    {
        $data = $this->validateDetails($request, false);

        $before = null;

        try {
            $before = $this->normalize($polar->getDiscount($discount));
        } catch (IntegrationException) {
            $before = null;
        }

        try {
            $polar->updateDiscount($discount, $this->payload($data, false));
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'Polar could not update the promo code. '.$exception->getMessage());
        }

        $name = trim((string) ($data['name'] ?? '')) !== '' ? trim((string) $data['name']) : $data['code'];
        $valueLabel = $data['type'] === 'percentage'
            ? rtrim(rtrim(number_format((float) $data['value'], 2, '.', ''), '0'), '.').'%'
            : '$'.number_format((float) $data['value'], 2);
        $changes = [];

        if ($before !== null) {
            $oldValue = ($before['type'] ?? '') === 'percentage'
                ? rtrim(rtrim(number_format((float) ($before['value'] ?? 0), 2, '.', ''), '0'), '.').'%'
                : '$'.number_format((float) ($before['value'] ?? 0), 2);

            $changes = Activity::changes([
                'code' => $before['code'] ?? '',
                'name' => $before['name'] ?? '',
                'value' => $oldValue,
                'ends_at' => $before['ends_date'] ?? '',
            ], [
                'code' => $data['code'],
                'name' => $name,
                'value' => $valueLabel,
                'ends_at' => ! empty($data['ends_at']) ? Carbon::parse($data['ends_at'])->toDateString() : '',
            ]);
        }

        Activity::log('discount.updated', 'Updated Polar promo code '.$data['code'].'.', ['discount_id' => $discount], $changes);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Promo code '.$data['code'].' is updated in Polar.');
    }

    public function destroy(string $discount, PolarClient $polar): RedirectResponse
    {
        try {
            $polar->deleteDiscount($discount);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Polar could not delete the promo code. '.$exception->getMessage());
        }

        Activity::log('discount.deleted', 'Deleted a Polar promo code.');

        return back()->with('status', 'Promo code deleted from Polar.');
    }

    /**
     * Old cart coupons saved in FreeNetly before promo codes moved to Polar.
     * The cart still accepts them; admins can pause or delete them here.
     */
    public function localUpdate(Request $request, Coupon $coupon): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $wasActive = $coupon->is_active ? 'active' : 'paused';

        $coupon->update(['is_active' => (bool) $data['active']]);

        Activity::log('coupon.updated', 'Cart promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'paused').'.', ['coupon_id' => $coupon->id], [
            'is_active' => ['old' => $wasActive, 'new' => $coupon->is_active ? 'active' : 'paused'],
        ]);

        return back()->with('status', 'Cart promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'paused').'.');
    }

    public function localDestroy(Coupon $coupon): RedirectResponse
    {
        $code = $coupon->code;
        $coupon->delete();

        Activity::log('coupon.deleted', 'Deleted cart promo code '.$code);

        return back()->with('status', 'Cart promo code '.$code.' is deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validateDetails(Request $request, bool $creating): array
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'type' => (string) $request->input('type') === 'fixed' ? 'fixed' : 'percentage',
        ]);

        $endsRules = ['nullable', 'date'];

        if ($creating) {
            $endsRules[] = 'after_or_equal:today';
        }

        if ($request->filled('starts_at')) {
            $endsRules[] = 'after_or_equal:starts_at';
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
            'name' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => $endsRules,
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'max_redemptions_per_customer' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'products' => ['nullable', 'array'],
            'products.*' => ['string', 'max:120'],
        ], [
            'code.regex' => 'Use letters and numbers only.',
            'ends_at.after_or_equal' => 'The end date must be on or after the start date.',
        ]);

        if ($data['type'] === 'percentage' && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percent discount cannot be more than 100.']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payload(array $data, bool $creating): array
    {
        $payload = [
            'name' => trim((string) ($data['name'] ?? '')) !== '' ? trim((string) $data['name']) : $data['code'],
            'code' => $data['code'],
            'starts_at' => ! empty($data['starts_at']) ? Carbon::parse($data['starts_at'])->startOfDay()->toIso8601String() : null,
            'ends_at' => ! empty($data['ends_at']) ? Carbon::parse($data['ends_at'])->endOfDay()->toIso8601String() : null,
            'max_redemptions' => ! empty($data['max_redemptions']) ? (int) $data['max_redemptions'] : null,
            'max_redemptions_per_customer' => ! empty($data['max_redemptions_per_customer']) ? (int) $data['max_redemptions_per_customer'] : null,
        ];

        $products = array_values(array_unique(array_filter(array_map('strval', (array) ($data['products'] ?? [])), fn ($id) => trim($id) !== '')));

        if ($creating) {
            $payload['duration'] = 'once';
            $payload['type'] = $data['type'];

            if ($products !== []) {
                $payload['products'] = $products;
            }
        } else {
            // An empty list removes the product limit in Polar (all products).
            $payload['products'] = $products;
        }

        if ($data['type'] === 'percentage') {
            $payload['basis_points'] = (int) round((float) $data['value'] * 100);
        } else {
            $payload['amounts'] = ['usd' => (int) round((float) $data['value'] * 100)];
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $discount
     * @return array{id: string, code: string, name: string, type: string, value: float, label: string, redemptions: int, max: int|null, max_per_customer: int|null, starts_at: string|null, ends_at: string|null, starts_date: string|null, ends_date: string|null, active: bool, product_ids: list<string>, product_names: list<string>}
     */
    private function normalize(array $discount): array
    {
        $type = (string) ($discount['type'] ?? '');
        $isPercentage = $type === 'percentage';
        $percent = ((int) ($discount['basis_points'] ?? 0)) / 100;
        $fixed = ((float) ($discount['amounts']['usd'] ?? $discount['amount'] ?? 0)) / 100;

        if ($isPercentage) {
            $label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').'%';
        } else {
            $label = '$'.number_format($fixed, 2);
        }

        $startsAt = is_string($discount['starts_at'] ?? null) ? $discount['starts_at'] : null;
        $endsAt = is_string($discount['ends_at'] ?? null) ? $discount['ends_at'] : null;
        $max = isset($discount['max_redemptions']) ? (int) $discount['max_redemptions'] : null;
        $maxPerCustomer = isset($discount['max_redemptions_per_customer']) ? (int) $discount['max_redemptions_per_customer'] : null;
        $redemptions = (int) ($discount['redemptions_count'] ?? 0);

        $active = true;

        if ($startsAt !== null && Carbon::parse($startsAt)->isFuture()) {
            $active = false;
        }

        if ($endsAt !== null && Carbon::parse($endsAt)->isPast()) {
            $active = false;
        }

        if ($max !== null && $redemptions >= $max) {
            $active = false;
        }

        $productIds = [];
        $productNames = [];

        foreach (($discount['products'] ?? []) as $product) {
            if (is_array($product) && isset($product['id'])) {
                $productIds[] = (string) $product['id'];
                $productNames[] = (string) ($product['name'] ?? $product['id']);
            }
        }

        return [
            'id' => (string) ($discount['id'] ?? ''),
            'code' => (string) ($discount['code'] ?? ''),
            'name' => (string) ($discount['name'] ?? ''),
            'type' => $isPercentage ? 'percentage' : 'fixed',
            'value' => $isPercentage ? $percent : $fixed,
            'label' => $label,
            'redemptions' => $redemptions,
            'max' => $max,
            'max_per_customer' => $maxPerCustomer,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
            'starts_date' => $startsAt ? Carbon::parse($startsAt)->format('Y-m-d') : null,
            'ends_date' => $endsAt ? Carbon::parse($endsAt)->format('Y-m-d') : null,
            'active' => $active,
            'product_ids' => $productIds,
            'product_names' => $productNames,
        ];
    }
}
