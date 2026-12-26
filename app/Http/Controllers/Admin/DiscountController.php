<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Services\PolarClient;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Promo codes live in Polar as discounts. Customers type them on the Polar
 * checkout page; this page lists, creates, pauses and deletes them through
 * the Polar API.
 */
class DiscountController extends Controller
{
    public function index(PolarClient $polar): View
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

        return view('admin.discounts.index', [
            'configured' => $polar->configured(),
            'environment' => $polar->environment(),
            'discounts' => $discounts,
            'error' => $error,
            'localCoupons' => Coupon::orderByDesc('id')->get(),
        ]);
    }

    /**
     * Promo codes that apply in the OneNetly cart and checkout.
     */
    public function localStore(Request $request): RedirectResponse
    {
        $request->merge([
            'code' => strtoupper(trim((string) $request->input('code'))),
            'type' => $request->input('type') === 'fixed' ? 'fixed' : 'percent',
        ]);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9]+$/', 'unique:coupons,code'],
            'type' => ['required', Rule::in(['percent', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'min_total' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'expires_at' => ['nullable', 'date', 'after_or_equal:today'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], [
            'code.regex' => 'Use letters and numbers only.',
            'code.unique' => 'A promo code with this name already exists.',
        ]);

        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percent discount cannot be more than 100.']);
        }

        $coupon = Coupon::create([
            'code' => $data['code'],
            'type' => $data['type'],
            'value' => $data['value'],
            'min_total' => $data['min_total'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'used_count' => 0,
            'is_active' => true,
        ]);

        Activity::log('coupon.created', 'Created cart promo code '.$coupon->code);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Cart promo code '.$coupon->code.' is created.');
    }

    public function localUpdate(Request $request, Coupon $coupon): RedirectResponse
    {
        $data = $request->validate([
            'active' => ['required', 'boolean'],
        ]);

        $coupon->update(['is_active' => (bool) $data['active']]);

        Activity::log('coupon.updated', 'Cart promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'paused').'.');

        return back()->with('status', 'Cart promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'paused').'.');
    }

    public function localDestroy(Coupon $coupon): RedirectResponse
    {
        $code = $coupon->code;
        $coupon->delete();

        Activity::log('coupon.deleted', 'Deleted cart promo code '.$code);

        return back()->with('status', 'Cart promo code '.$code.' is deleted.');
    }

    public function store(Request $request, PolarClient $polar): RedirectResponse
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'min:3', 'max:64', 'regex:/^[A-Za-z0-9]+$/'],
            'name' => ['nullable', 'string', 'max:120'],
            'type' => ['required', Rule::in(['percentage', 'fixed'])],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'ends_at' => ['nullable', 'date', 'after:now'],
            'max_redemptions' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
        ], [
            'code.regex' => 'Use letters and numbers only.',
        ]);

        if ($data['type'] === 'percentage' && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percent discount cannot be more than 100.']);
        }

        $payload = [
            'name' => trim((string) ($data['name'] ?? '')) !== '' ? trim((string) $data['name']) : $data['code'],
            'code' => $data['code'],
            'type' => $data['type'],
            'duration' => 'once',
        ];

        if ($data['type'] === 'percentage') {
            $payload['basis_points'] = (int) round((float) $data['value'] * 100);
        } else {
            $payload['amounts'] = ['usd' => (int) round((float) $data['value'] * 100)];
        }

        if (! empty($data['ends_at'])) {
            $payload['ends_at'] = Carbon::parse($data['ends_at'])->endOfDay()->toIso8601String();
        }

        if (! empty($data['max_redemptions'])) {
            $payload['max_redemptions'] = (int) $data['max_redemptions'];
        }

        try {
            $polar->createDiscount($payload);
        } catch (IntegrationException $exception) {
            return back()->withInput()->with('error', 'Polar could not create the promo code. '.$exception->getMessage());
        }

        Activity::log('discount.created', 'Created Polar promo code '.$data['code']);

        return redirect()->route('admin.discounts.index')
            ->with('status', 'Promo code '.$data['code'].' created in Polar. Customers can use it on the Polar checkout page.');
    }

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

        Activity::log('discount.updated', 'Polar promo code is now '.($active ? 'active' : 'paused').'.');

        return back()->with('status', 'Promo code is now '.($active ? 'active' : 'paused').' in Polar.');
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
     * @param  array<string, mixed>  $discount
     * @return array{id: string, code: string, name: string, label: string, redemptions: int, max: int|null, ends_at: string|null, active: bool}
     */
    private function normalize(array $discount): array
    {
        $type = (string) ($discount['type'] ?? '');
        $label = '—';

        if ($type === 'percentage') {
            $percent = ((int) ($discount['basis_points'] ?? 0)) / 100;
            $label = rtrim(rtrim(number_format($percent, 2, '.', ''), '0'), '.').'%';
        } elseif ($type === 'fixed') {
            $cents = $discount['amounts']['usd'] ?? $discount['amount'] ?? 0;
            $label = '$'.number_format(((float) $cents) / 100, 2);
        }

        $endsAt = is_string($discount['ends_at'] ?? null) ? $discount['ends_at'] : null;
        $max = isset($discount['max_redemptions']) ? (int) $discount['max_redemptions'] : null;
        $redemptions = (int) ($discount['redemptions_count'] ?? 0);

        $active = true;

        if ($endsAt !== null && Carbon::parse($endsAt)->isPast()) {
            $active = false;
        }

        if ($max !== null && $redemptions >= $max) {
            $active = false;
        }

        return [
            'id' => (string) ($discount['id'] ?? ''),
            'code' => (string) ($discount['code'] ?? ''),
            'name' => (string) ($discount['name'] ?? ''),
            'label' => $label,
            'redemptions' => $redemptions,
            'max' => $max,
            'ends_at' => $endsAt,
            'active' => $active,
        ];
    }
}
