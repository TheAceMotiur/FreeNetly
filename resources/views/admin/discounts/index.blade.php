@extends('layouts.admin')

@section('title', 'Promo codes')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Manage</span>
        <h1>Promo codes.</h1>
        <p>Promo codes are managed in Polar. Customers enter the code on the Polar checkout page.</p>
    </div>
</div>

@if (! $configured)
    <div class="card empty">
        Connect Polar first in <a href="{{ route('admin.integrations.index') }}" style="color: var(--text); text-decoration: underline; text-underline-offset: 3px;">Integrations</a> to add promo codes.
    </div>
@else
    @if ($error)
        <div class="alert alert-error" role="alert">{{ $error }}</div>
    @endif

    <div class="admin-stats">
        <div class="mini-stat">
            <b>{{ count($discounts) }}</b>
            <span>All codes ({{ $environment }})</span>
        </div>
        <div class="mini-stat">
            <b>{{ count(array_filter($discounts, fn ($discount) => $discount['active'])) }}</b>
            <span>Active</span>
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
                    @error('type') <p class="error-text">{{ $message }}</p> @enderror
                </div>
                <div class="field">
                    <label for="value">Value</label>
                    <input class="input" id="value" name="value" type="number" step="0.01" min="0.01" value="{{ old('value') }}" placeholder="10" required>
                    <p class="hint">Percent (1 to 100) or dollar amount.</p>
                    @error('value') <p class="error-text">{{ $message }}</p> @enderror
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
            </div>
            <div class="form-actions">
                <button type="submit" class="btn btn-light">Create promo code</button>
            </div>
        </form>
    </div>

    @if (empty($discounts))
        <div class="card empty">No promo codes in Polar yet.</div>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Name</th>
                        <th>Discount</th>
                        <th>Expires</th>
                        <th>Uses</th>
                        <th>Status</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($discounts as $discount)
                        <tr>
                            <td class="num" style="font-size: 14px;">{{ $discount['code'] !== '' ? $discount['code'] : '—' }}</td>
                            <td>{{ $discount['name'] }}</td>
                            <td>{{ $discount['label'] }}</td>
                            <td class="num muted">{{ $discount['ends_at'] ? \Illuminate\Support\Carbon::parse($discount['ends_at'])->format('M j, Y') : '—' }}</td>
                            <td class="num muted">{{ $discount['redemptions'] }}{{ $discount['max'] !== null ? ' / '.$discount['max'] : '' }}</td>
                            <td>
                                @if ($discount['active'])
                                    <span class="badge badge-active">Active</span>
                                @else
                                    <span class="badge badge-cancelled">Paused</span>
                                @endif
                            </td>
                            <td>
                                <div class="actions">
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
        <p class="hint" style="margin-top: 12px;">Pausing a code sets its end date to now. Activating it clears the end date, so a code that expired on its own must be checked before you activate it again.</p>
    @endif
@endif
@endsection
