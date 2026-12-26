<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CouponController extends Controller
{
    public function index(): View
    {
        return view('admin.coupons.index', [
            'coupons' => Coupon::latest()->get(),
            'activeCount' => Coupon::where('is_active', true)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);

        Coupon::create($data);
        Activity::log('coupon.created', 'Created promo code '.$data['code']);

        return redirect()->route('admin.coupons.index')
            ->with('status', 'Promo code '.$data['code'].' created.');
    }

    public function toggle(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);
        Activity::log('coupon.toggled', 'Promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'inactive').'.');

        return back()->with('status', 'Promo code '.$coupon->code.' is now '.($coupon->is_active ? 'active' : 'inactive').'.');
    }

    public function destroy(Coupon $coupon): RedirectResponse
    {
        $code = $coupon->code;
        $coupon->delete();
        Activity::log('coupon.deleted', 'Deleted promo code '.$code);

        return back()->with('status', 'Promo code '.$code.' deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:coupons,code'],
            'type' => ['required', Rule::in(Coupon::TYPES)],
            'value' => ['required', 'numeric', 'min:0.01', 'max:100000'],
            'min_total' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'expires_at' => ['nullable', 'date'],
            'max_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ], [
            'code.unique' => 'This promo code already exists.',
            'code.alpha_dash' => 'Use letters, numbers, hyphens and underscores only.',
        ]);

        if ($data['type'] === 'percent' && (float) $data['value'] > 100) {
            throw ValidationException::withMessages(['value' => 'A percent discount cannot be more than 100.']);
        }

        return [
            'code' => $data['code'],
            'type' => $data['type'],
            'value' => $data['value'],
            'min_total' => $data['min_total'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'max_uses' => $data['max_uses'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
