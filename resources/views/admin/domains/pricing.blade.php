@extends('layouts.admin')

@section('title', 'Domain pricing')

@section('content')
<div class="admin-head">
    <div>
        <span class="eyebrow">Domains</span>
        <h1>Domain pricing.</h1>
        <p>Control Polar fees, profit, all extension prices, homepage highlights and which extensions are for sale.</p>
    </div>
    <div class="actions" style="flex-wrap: wrap;">
        <a href="{{ route('admin.domains.index') }}" class="btn btn-outline btn-sm">Domains</a>
        <form method="POST" action="{{ route('admin.domain-pricing.recalculate') }}" onsubmit="return confirm('Recalculate every extension price from the current rules? Manual price overrides will be replaced.');">
            @csrf
            <button type="submit" class="btn btn-outline btn-sm">Recalculate prices</button>
        </form>
        @if ($namesiloConfigured)
            <form method="POST" action="{{ route('admin.integrations.namesilo.import-tlds') }}">
                @csrf
                <button type="submit" class="btn btn-light btn-sm">Import all TLDs from NameSilo</button>
            </form>
        @else
            <a href="{{ route('admin.integrations.index') }}" class="btn btn-outline btn-sm">Connect NameSilo to import</a>
        @endif
    </div>
</div>

<div class="stats" style="margin-bottom: 18px;">
    <div class="stat"><b>{{ $stats['total'] }}</b><span>Imported extensions</span></div>
    <div class="stat"><b>{{ $stats['active'] }}</b><span>For sale</span></div>
    <div class="stat"><b>{{ $stats['highlights'] }}</b><span>Homepage highlights</span></div>
    <div class="stat"><b>{{ $stats['custom'] }}</b><span>Manual prices</span></div>
</div>

<div class="card" style="margin-bottom: 18px;">
    <span class="eyebrow">Pricing rules</span>
    <h2 style="margin-top: 14px; font-size: 24px;">Polar fees and profit</h2>
    <p class="hint" style="margin-top: 10px;">
        Automatic price = (NameSilo cost + profit + fixed fee) ÷ (1 − total fee percent ÷ 100), rounded up to the next cent.
        Saved total Polar fee: <b>{{ rtrim(rtrim(number_format((float) $rules['total_fee_percent'], 2), '0'), '.') }}%</b>
        @if ($rules['include_non_us_fee'])
            (includes the non-US card fee for every sale)
        @else
            (non-US card fee is off)
        @endif
        + <b>${{ number_format((float) $rules['fee_fixed'], 2) }}</b>.
    </p>

    <form method="POST" action="{{ route('admin.domain-pricing.rules') }}" style="margin-top: 18px;">
        @csrf
        <div class="form-grid">
            <div class="field">
                <label for="fee_percent">Polar fee percent (%)</label>
                <input class="input" id="fee_percent" name="fee_percent" type="number" step="0.01" min="0" max="50" value="{{ old('fee_percent', $rules['fee_percent']) }}" required>
                <p class="hint">For example 5 for Polar Starter.</p>
                @error('fee_percent') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="fee_fixed">Polar fixed fee (USD)</label>
                <input class="input" id="fee_fixed" name="fee_fixed" type="number" step="0.01" min="0" max="100" value="{{ old('fee_fixed', $rules['fee_fixed']) }}" required>
                <p class="hint">For example 0.50.</p>
                @error('fee_fixed') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="non_us_fee_percent">Non-US card fee percent (%)</label>
                <input class="input" id="non_us_fee_percent" name="non_us_fee_percent" type="number" step="0.01" min="0" max="50" value="{{ old('non_us_fee_percent', $rules['non_us_fee_percent']) }}" required>
                <p class="hint">Polar charges 1.5% extra for cards issued outside the US. It is on by default for every sale.</p>
                @error('non_us_fee_percent') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field">
                <label for="profit">Profit per domain (USD)</label>
                <input class="input" id="profit" name="profit" type="number" step="0.01" min="0" max="10000" value="{{ old('profit', $rules['profit']) }}" required>
                <p class="hint">Money you keep after the NameSilo cost and Polar fees.</p>
                @error('profit') <p class="error-text">{{ $message }}</p> @enderror
            </div>
            <div class="field full">
                <label class="check">
                    <input type="checkbox" name="include_non_us_fee" value="1" @checked(old('include_non_us_fee', $rules['include_non_us_fee']))>
                    Add the non-US card fee to every price (safe for all customers)
                </label>
                <p class="hint">Keep this on to cover customers with cards issued outside the US.</p>
            </div>
        </div>
        <div class="form-actions">
            <button type="submit" class="btn btn-light">Save pricing rules</button>
        </div>
    </form>
</div>

<div class="card" style="margin-bottom: 18px;">
    <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between;">
        <div>
            <span class="eyebrow">Extensions</span>
            <h2 style="margin-top: 12px; font-size: 24px;">All domain extensions</h2>
            <p class="hint" style="margin-top: 8px;">
                @if ($stats['imported_at'])
                    Last NameSilo import: {{ $stats['imported_at'] }}.
                @else
                    No extensions are imported yet.
                @endif
                Edit any extension to set manual prices, change its homepage highlight, order or sale status. Manual prices are kept on the next import.
            </p>
        </div>
    </div>

    <form method="GET" action="{{ route('admin.domain-pricing.index') }}" class="actions" style="margin-top: 16px; max-width: 720px; flex-wrap: wrap;">
        <input type="search" name="q" value="{{ $q }}" class="input" placeholder="Search extension, e.g. com" aria-label="Search extensions" style="flex: 1; min-width: 180px;">
        <select name="show" class="select" style="width: auto;" aria-label="Filter extensions">
            <option value="all" @selected($show === 'all')>All extensions</option>
            <option value="highlights" @selected($show === 'highlights')>Homepage highlights</option>
            <option value="active" @selected($show === 'active')>For sale</option>
            <option value="inactive" @selected($show === 'inactive')>Hidden from sale</option>
            <option value="custom" @selected($show === 'custom')>Manual prices</option>
        </select>
        <button type="submit" class="btn btn-outline btn-sm">Filter</button>
        @if ($q !== '' || $show !== 'all')
            <a href="{{ route('admin.domain-pricing.index') }}" class="btn btn-outline btn-sm">Clear</a>
        @endif
    </form>

    @if ($tlds->isEmpty())
        <div class="empty" style="padding-bottom: 0; margin-top: 18px;">
            @if ($stats['total'] === 0)
                No extensions are imported yet. Connect NameSilo in Integrations, then click Import all TLDs from NameSilo above.
            @else
                No extension matches this filter.
            @endif
        </div>
    @else
        <div class="table-wrap" style="margin-top: 18px;">
            <table class="table">
                <thead>
                    <tr>
                        <th>Extension</th>
                        <th>NameSilo cost</th>
                        <th>Sale price</th>
                        <th>Renewal</th>
                        <th>Transfer</th>
                        <th>Homepage</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($tlds as $row)
                        @php($auto = $autoPrices[$row->id] ?? null)
                        <tr>
                            <td>
                                <div class="cell-title mono">.{{ $row->tld }}</div>
                                <div class="cell-sub">{{ $row->label ?: \App\Support\DomainPricing::labelFor($row->tld) }}</div>
                                <div class="cell-sub">Order: {{ $row->sort_order }}</div>
                            </td>
                            <td>
                                <div class="num">${{ number_format((float) $row->registration_cost, 2) }}</div>
                                <div class="cell-sub">Renew ${{ number_format((float) ($row->renewal_cost ?? $row->registration_cost), 2) }}</div>
                                <div class="cell-sub">Transfer ${{ number_format((float) ($row->transfer_cost ?? $row->registration_cost), 2) }}</div>
                            </td>
                            <td>
                                <div class="num">${{ number_format((float) $row->price, 2) }}</div>
                                @if ($row->is_custom_price)
                                    <span class="badge badge-pending">Manual</span>
                                    @if ($auto)
                                        <div class="cell-sub">Auto: ${{ number_format($auto['price'], 2) }}</div>
                                    @endif
                                @endif
                            </td>
                            <td class="num">${{ number_format((float) ($row->renewal_price ?? $row->price), 2) }}</td>
                            <td class="num">${{ number_format((float) ($row->transfer_price ?? $row->price), 2) }}</td>
                            <td>
                                @if ($row->is_highlight)
                                    <span class="badge badge-active">Highlight</span>
                                @else
                                    <span class="badge">No</span>
                                @endif
                            </td>
                            <td>
                                @if ($row->is_active)
                                    <span class="badge badge-active">For sale</span>
                                @else
                                    <span class="badge badge-cancelled">Hidden</span>
                                @endif
                            </td>
                            <td>
                                <details>
                                    <summary class="hint" style="cursor: pointer;">Edit</summary>
                                    <form method="POST" action="{{ route('admin.domain-pricing.update', $row) }}" style="margin-top: 10px; min-width: 250px;">
                                        @csrf
                                        @method('PATCH')
                                        <div class="field">
                                            <label for="price_{{ $row->id }}">Sale price (USD)</label>
                                            <input class="input mono" id="price_{{ $row->id }}" name="price" type="number" step="0.01" min="0" max="999999.99" required value="{{ old('price', number_format((float) $row->price, 2, '.', '')) }}">
                                            @if ($auto)
                                                <p class="hint">Automatic: ${{ number_format($auto['price'], 2) }}</p>
                                            @endif
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label for="renewal_price_{{ $row->id }}">Renewal price (USD)</label>
                                            <input class="input mono" id="renewal_price_{{ $row->id }}" name="renewal_price" type="number" step="0.01" min="0" max="999999.99" value="{{ old('renewal_price', number_format((float) ($row->renewal_price ?? $row->price), 2, '.', '')) }}">
                                            @if ($auto)
                                                <p class="hint">Automatic: ${{ number_format($auto['renewal_price'], 2) }}</p>
                                            @endif
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label for="transfer_price_{{ $row->id }}">Transfer price (USD)</label>
                                            <input class="input mono" id="transfer_price_{{ $row->id }}" name="transfer_price" type="number" step="0.01" min="0" max="999999.99" value="{{ old('transfer_price', number_format((float) ($row->transfer_price ?? $row->price), 2, '.', '')) }}">
                                            @if ($auto)
                                                <p class="hint">Automatic: ${{ number_format($auto['transfer_price'], 2) }}</p>
                                            @endif
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label for="label_{{ $row->id }}">Label</label>
                                            <input class="input" id="label_{{ $row->id }}" name="label" type="text" maxlength="100" value="{{ old('label', $row->label) }}">
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label for="sort_order_{{ $row->id }}">Sort order</label>
                                            <input class="input" id="sort_order_{{ $row->id }}" name="sort_order" type="number" min="0" max="100000" value="{{ old('sort_order', $row->sort_order) }}">
                                            <p class="hint">Lower numbers show first on the homepage and price list.</p>
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label class="check">
                                                <input type="checkbox" name="is_highlight" value="1" @checked($row->is_highlight)>
                                                Show on the homepage highlights
                                            </label>
                                        </div>
                                        <div class="field" style="margin-top: 8px;">
                                            <label class="check">
                                                <input type="checkbox" name="is_active" value="1" @checked($row->is_active)>
                                                For sale (search, cart and price list)
                                            </label>
                                        </div>
                                        <div class="actions" style="margin-top: 10px; flex-wrap: wrap;">
                                            <button type="submit" class="btn btn-light btn-sm">Save</button>
                                        </div>
                                    </form>
                                    <form method="POST" action="{{ route('admin.domain-pricing.auto', $row) }}" style="margin-top: 8px;" onsubmit="return confirm('Reset .{{ $row->tld }} to the automatic price?');">
                                        @csrf
                                        <button type="submit" class="btn btn-outline btn-sm">Use automatic price</button>
                                    </form>
                                </details>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $tlds->links('partials.pagination') }}
    @endif
</div>
@endsection
