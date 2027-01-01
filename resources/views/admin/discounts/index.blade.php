@extends('layouts.admin')

@section('title', 'Promo codes')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Promo codes.</h1>
        <p>All promo codes live in Polar. Create them here; the same codes work in the FreeNetly cart, on the checkout page, and on the Polar checkout page.</p>
    </div>
</div>

@if (! $configured)
    <div class="card empty">
        Connect Polar first in <a href="{{ route('admin.integrations.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Integrations</a> to manage promo codes.
    </div>
@else
    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    <div class="admin-stats">
        <div class="mini-stat">
            <b>{{ $allCount }}</b>
            <span>All codes ({{ $environment }})</span>
        </div>
        <div class="mini-stat">
            <b>{{ $activeCount }}</b>
            <span>Active</span>
        </div>
        <div class="mini-stat">
            <b>{{ $totalUses }}</b>
            <span>Total uses</span>
        </div>
    </div>

    <div class="card" style="margin-bottom: 18px;">
        <span class="eyebrow">New promo code</span>

        <form method="POST" action="{{ route('admin.discounts.store') }}" style="margin-top: 18px;">
            @csrf
            <div class="form-grid">
                <div class="field">
                    <label for="code">Code</label>
                    <input class="input" id="code" name="code" type="text" value="{{ old('code') }}" placeholder="SAVE10" required minlength="3" maxlength="64" style="text-transform: uppercase;">
                    <p class="hint">Letters and numbers only.</p>
                    @error('code') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="name">Name (optional)</label>
                    <input class="input" id="name" name="name" type="text" value="{{ old('name') }}" placeholder="Same as code" maxlength="120">
                    @error('name') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="type">Type</label>
                    <select class="select" id="type" name="type">
                        @foreach (['percentage' => 'Percent off', 'fixed' => 'Fixed amount off (USD)'] as $value => $label)
                            <option value="{{ $value }}" @selected(old('type', 'percentage') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                    <p class="hint">Polar cannot change the type after you create the code.</p>
                    @error('type') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="value">Value</label>
                    <input class="input" id="value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value') }}" placeholder="10" required>
                    <p class="hint">Percent (1 to 100) or dollar amount.</p>
                    @error('value') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="starts_at">Starts on (optional)</label>
                    <input class="input" id="starts_at" name="starts_at" type="date" value="{{ old('starts_at') }}">
                    @error('starts_at') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="ends_at">Expires on (optional)</label>
                    <input class="input" id="ends_at" name="ends_at" type="date" value="{{ old('ends_at') }}">
                    @error('ends_at') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="max_redemptions">Maximum uses (optional)</label>
                    <input class="input" id="max_redemptions" name="max_redemptions" type="number" min="1" value="{{ old('max_redemptions') }}" placeholder="Unlimited">
                    @error('max_redemptions') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="max_redemptions_per_customer">Maximum uses per customer (optional)</label>
                    <input class="input" id="max_redemptions_per_customer" name="max_redemptions_per_customer" type="number" min="1" value="{{ old('max_redemptions_per_customer') }}" placeholder="Unlimited">
                    @error('max_redemptions_per_customer') <p class="error-text">{{ $message }}</p> @enderror
                </div>
            </div>
            @if ($plans->isNotEmpty())
                <div class="field full" style="margin-top: 18px;">
                    <label>Limit to hosting plans (optional)</label>
                    <p class="hint">Leave all unchecked to let the code work on every item. A checked plan needs a Polar product ID, set in Admin → Hosting plans.</p>
                    <div style="display: flex; flex-wrap: wrap; gap: 14px; margin-top: 10px;">
                        @foreach ($plans as $plan)
                            <label class="check">
                                <input type="checkbox" name="products[]" value="{{ $plan->polar_product_id }}" @checked(in_array($plan->polar_product_id, (array) old('products', []), true))>
                                {{ $plan->name }}
                            </label>
                        @endforeach
                    </div>
                    @error('products') <p class="error-text">{{ $message }}</p> @enderror
                </div>
            @else
                <p class="hint" style="margin-top: 14px;">To limit a code to one hosting plan, add a Polar product ID to that plan in Admin → Hosting plans first.</p>
            @endif
            <div class="form-actions">
                <button type="submit" class="btn btn-light">Create promo code</button>
            </div>
        </form>
    </div>

    <form method="GET" action="{{ route('admin.discounts.index') }}" class="actions" style="margin-bottom: 16px; max-width: 460px;">
        @if ($status)
            <input type="hidden" name="status" value="{{ $status }}">
        @endif
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Search code or name" aria-label="Search promo codes" style="flex: 1; min-width: 0;">
        <button type="submit" class="btn btn-outline btn-sm">Search</button>
        @if ($q !== '' || $status !== null)
            <a href="{{ route('admin.discounts.index') }}" class="btn btn-outline btn-sm">Clear</a>
        @endif
    </form>

    <div class="filter-tabs">
        <a href="{{ route('admin.discounts.index', array_filter(['q' => $q])) }}" class="filter-tab {{ $status === null ? 'active' : '' }}">
            All <span class="count">{{ $allCount }}</span>
        </a>
        <a href="{{ route('admin.discounts.index', array_filter(['q' => $q, 'status' => 'active'])) }}" class="filter-tab {{ $status === 'active' ? 'active' : '' }}">
            Active <span class="count">{{ $activeCount }}</span>
        </a>
        <a href="{{ route('admin.discounts.index', array_filter(['q' => $q, 'status' => 'paused'])) }}" class="filter-tab {{ $status === 'paused' ? 'active' : '' }}">
            Paused / Ended <span class="count">{{ $allCount - $activeCount }}</span>
        </a>
    </div>

    @if (empty($discounts))
        <div class="card empty">{{ $allCount > 0 ? 'No promo codes match this search or filter.' : 'No promo codes in Polar yet.' }}</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Discount</th>
                        <th>Products</th>
                        <th>Starts / Ends</th>
                        <th>Uses</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($discounts as $discount)
                        <tr>
                            <td class="num" style="font-size: 14px;">
                                {{ $discount['code'] !== '' ? $discount['code'] : '—' }}
                                @if ($discount['code'] !== '')
                                    <div class="actions" style="margin-top: 6px;">
                                        <button type="button" class="btn btn-outline btn-sm" onclick="copyPromo('{{ $discount['code'] }}', this)">Copy code</button>
                                        <button type="button" class="btn btn-outline btn-sm" onclick="copyPromo('{{ route('cart.index', ['promo' => $discount['code']]) }}', this)">Copy link</button>
                                    </div>
                                @endif
                            </td>
                            <td>{{ $discount['name'] }}</td>
                            <td>{{ $discount['label'] }}</td>
                            <td class="muted" style="font-size: 13px;">{{ empty($discount['product_names']) ? 'All products' : 'Limited: '.implode(', ', $discount['product_names']) }}</td>
                            <td class="num muted">
                                {{ $discount['starts_date'] ? \Illuminate\Support\Carbon::parse($discount['starts_date'])->format('M j, Y') : 'Any' }}
                                –
                                {{ $discount['ends_at'] ? \Illuminate\Support\Carbon::parse($discount['ends_at'])->format('M j, Y') : 'Never' }}
                            </td>
                            <td class="num muted">
                                {{ $discount['redemptions'] }}{{ $discount['max'] !== null ? ' / '.$discount['max'] : '' }}
                                @if ($discount['max_per_customer'] !== null)
                                    <br><span style="font-size: 12px;">max {{ $discount['max_per_customer'] }} per customer</span>
                                @endif
                            </td>
                            <td>
                                @if ($discount['active'])
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">Paused / Ended</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <a href="{{ route('admin.discounts.edit', $discount['id']) }}" class="btn btn-outline btn-sm">Edit</a>
                                    <form method="POST" action="{{ route('admin.discounts.update', $discount['id']) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $discount['active'] ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-outline btn-sm">{{ $discount['active'] ? 'Pause' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.discounts.destroy', $discount['id']) }}" onsubmit="return confirm('Delete promo code {{ $discount['code'] }} in Polar?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <p class="hint" style="margin-top: 12px;">Pausing a code sets its end date to now. Activating it clears the end date, so a code that expired on its own must be checked before you activate it again. When an invoice already has a promo code, Polar checkout does not accept a second code. A code limited to some plans applies only to those plans in the cart and on the Polar checkout page. The Copy link button gives a link like <span class="mono">/cart?promo=CODE</span>; the cart applies the code when the link opens.</p>
    @endif
@endif

@if ($localCoupons->isNotEmpty())
    <div style="margin-top: 34px;">
        <span class="eyebrow">Old cart-only codes</span>
        <p class="hint" style="margin-top: 8px;">These codes are saved in FreeNetly, not in Polar. The cart still accepts them. Create new codes above so they work in Polar too.</p>
        <div class="table-wrap" style="margin-top: 14px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Discount</th>
                        <th>Minimum</th>
                        <th>Expires</th>
                        <th>Uses</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($localCoupons as $localCoupon)
                        <tr>
                            <td class="num" style="font-size: 14px;">{{ $localCoupon->code }}</td>
                            <td>{{ $localCoupon->label() }}</td>
                            <td class="num muted">{{ $localCoupon->min_total !== null ? '$'.number_format((float) $localCoupon->min_total, 2) : '—' }}</td>
                            <td class="num muted">{{ $localCoupon->expires_at?->format('M j, Y') ?? '—' }}</td>
                            <td class="num muted">{{ $localCoupon->used_count }}{{ $localCoupon->max_uses !== null ? ' / '.$localCoupon->max_uses : '' }}</td>
                            <td>
                                @if ($localCoupon->is_active && ! $localCoupon->isExpired() && ! $localCoupon->isExhausted())
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">{{ $localCoupon->is_active ? 'Ended' : 'Paused' }}</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
                                    <form method="POST" action="{{ route('admin.coupons.update', $localCoupon) }}">
                                        @csrf
                                        @method('PATCH')
                                        <input type="hidden" name="active" value="{{ $localCoupon->is_active ? 0 : 1 }}">
                                        <button type="submit" class="btn btn-outline btn-sm">{{ $localCoupon->is_active ? 'Pause' : 'Activate' }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.coupons.destroy', $localCoupon) }}" onsubmit="return confirm('Delete cart promo code {{ $localCoupon->code }}?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
<script>
function copyPromo(text, button) {
    const original = button.textContent;
    const done = () => {
        button.textContent = 'Copied';
        setTimeout(() => { button.textContent = original; }, 1200);
    };

    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(done);
    } else {
        const input = document.createElement('input');
        input.value = text;
        document.body.appendChild(input);
        input.select();
        document.execCommand('copy');
        input.remove();
        done();
    }
}
</script>
@endsection
