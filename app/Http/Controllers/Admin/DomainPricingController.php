<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DomainTld;
use App\Services\NameSiloClient;
use App\Support\Activity;
use App\Support\DomainPricing;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admin control for domain fees, profit, imported TLD prices, homepage
 * highlights and which extensions are for sale.
 */
class DomainPricingController extends Controller
{
    public function index(Request $request, NameSiloClient $namesilo): View
    {
        $q = strtolower(trim((string) $request->query('q', '')));
        $show = (string) $request->query('show', 'all');
        $show = in_array($show, ['all', 'highlights', 'active', 'inactive', 'custom'], true) ? $show : 'all';

        $query = DomainTld::query();

        if ($q !== '') {
            $query->where('tld', 'like', '%'.$q.'%');
        }

        match ($show) {
            'highlights' => $query->where('is_highlight', true),
            'active' => $query->where('is_active', true),
            'inactive' => $query->where('is_active', false),
            'custom' => $query->where('is_custom_price', true),
            default => null,
        };

        $tlds = $query->orderBy('sort_order')->orderBy('tld')->paginate(30)->withQueryString();

        $autoPrices = [];

        foreach ($tlds as $row) {
            $autoPrices[$row->id] = DomainPricing::pricesForRow($row);
        }

        $latest = DomainTld::max('imported_at');

        return view('admin.domains.pricing', [
            'tlds' => $tlds,
            'q' => $q,
            'show' => $show,
            'autoPrices' => $autoPrices,
            'rules' => [
                'fee_percent' => (string) config('polar.fee_percent', 5.0),
                'fee_fixed' => (string) config('polar.fee_fixed', 0.50),
                'non_us_fee_percent' => (string) config('polar.non_us_fee_percent', 1.50),
                'include_non_us_fee' => (bool) config('polar.include_non_us_fee', true),
                'profit' => (string) config('domains.profit', 1.00),
                'total_fee_percent' => DomainPricing::polarFeePercent(),
            ],
            'stats' => [
                'total' => DomainTld::count(),
                'active' => DomainTld::where('is_active', true)->count(),
                'highlights' => DomainTld::where('is_highlight', true)->count(),
                'custom' => DomainTld::where('is_custom_price', true)->count(),
                'imported_at' => $latest ? \Illuminate\Support\Carbon::parse($latest)->format('M j, Y H:i') : null,
            ],
            'namesiloConfigured' => $namesilo->configured(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'fee_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'fee_fixed' => ['required', 'numeric', 'min:0', 'max:100'],
            'non_us_fee_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'profit' => ['required', 'numeric', 'min:0', 'max:10000'],
        ]);

        $includeNonUs = $request->boolean('include_non_us_fee');

        $old = [
            'fee_percent' => (string) config('polar.fee_percent', 5.0),
            'fee_fixed' => (string) config('polar.fee_fixed', 0.50),
            'non_us_fee_percent' => (string) config('polar.non_us_fee_percent', 1.50),
            'include_non_us_fee' => (bool) config('polar.include_non_us_fee', true) ? 'yes' : 'no',
            'profit' => (string) config('domains.profit', 1.00),
        ];

        $values = [
            'fee_percent' => round((float) $data['fee_percent'], 3),
            'fee_fixed' => round((float) $data['fee_fixed'], 2),
            'non_us_fee_percent' => round((float) $data['non_us_fee_percent'], 3),
            'include_non_us_fee' => $includeNonUs,
            'profit' => round((float) $data['profit'], 2),
        ];

        Settings::set('polar_fee_percent', (string) $values['fee_percent']);
        Settings::set('polar_fee_fixed', (string) $values['fee_fixed']);
        Settings::set('polar_non_us_fee_percent', (string) $values['non_us_fee_percent']);
        Settings::set('polar_include_non_us_fee', $includeNonUs ? '1' : '0');
        Settings::set('domain_profit', (string) $values['profit']);

        config([
            'polar.fee_percent' => $values['fee_percent'],
            'polar.fee_fixed' => $values['fee_fixed'],
            'polar.non_us_fee_percent' => $values['non_us_fee_percent'],
            'polar.include_non_us_fee' => $values['include_non_us_fee'],
            'domains.profit' => $values['profit'],
        ]);

        $new = [
            'fee_percent' => (string) $values['fee_percent'],
            'fee_fixed' => (string) $values['fee_fixed'],
            'non_us_fee_percent' => (string) $values['non_us_fee_percent'],
            'include_non_us_fee' => $includeNonUs ? 'yes' : 'no',
            'profit' => (string) $values['profit'],
        ];

        Activity::log('domain.pricing.rules', 'Saved domain pricing rules.', [], Activity::changes($old, $new));

        return back()->with('status', 'Pricing rules saved. Click Recalculate prices to apply them to every extension, or run Import to get new costs from NameSilo.');
    }

    public function recalculate(): RedirectResponse
    {
        $count = 0;

        DomainTld::query()->orderBy('id')->chunkById(100, function ($rows) use (&$count): void {
            foreach ($rows as $row) {
                $row->update(DomainPricing::pricesForRow($row) + ['is_custom_price' => false]);
                $count++;
            }
        });

        Activity::log('domain.pricing.recalculated', 'Recalculated '.$count.' domain extension price(s).');

        return back()->with('status', 'Recalculated '.$count.' extension price(s) from the current rules. Manual price overrides were replaced with automatic prices.');
    }

    public function updateTld(Request $request, DomainTld $domainTld): RedirectResponse
    {
        $data = $request->validate([
            'price' => ['required', 'numeric', 'min:0', 'max:999999.99'],
            'renewal_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'transfer_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'label' => ['nullable', 'string', 'max:100'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);

        $price = round((float) $data['price'], 2);
        $renewal = isset($data['renewal_price']) && $data['renewal_price'] !== '' ? round((float) $data['renewal_price'], 2) : $price;
        $transfer = isset($data['transfer_price']) && $data['transfer_price'] !== '' ? round((float) $data['transfer_price'], 2) : $price;
        $auto = DomainPricing::pricesForRow($domainTld);
        $isCustom = abs($price - $auto['price']) > 0.001
            || abs($renewal - $auto['renewal_price']) > 0.001
            || abs($transfer - $auto['transfer_price']) > 0.001;

        $label = trim((string) ($data['label'] ?? ''));
        $sortOrder = isset($data['sort_order']) && $data['sort_order'] !== ''
            ? (int) $data['sort_order']
            : (int) $domainTld->sort_order;

        $domainTld->update([
            'price' => $price,
            'renewal_price' => $renewal,
            'transfer_price' => $transfer,
            'label' => $label !== '' ? $label : DomainPricing::labelFor($domainTld->tld),
            'is_custom_price' => $isCustom,
            'is_highlight' => $request->boolean('is_highlight'),
            'is_active' => $request->boolean('is_active'),
            'sort_order' => $sortOrder,
        ]);

        Activity::log(
            'domain.pricing.updated',
            'Updated pricing for .'.$domainTld->tld.($isCustom ? ' with manual prices.' : ' with automatic prices.'),
            ['domain_tld_id' => $domainTld->id],
        );

        return back()->with('status', '.'.$domainTld->tld.' pricing saved. It is '.($domainTld->is_active ? 'for sale' : 'hidden from sale').' now.');
    }

    public function resetTld(DomainTld $domainTld): RedirectResponse
    {
        $auto = DomainPricing::pricesForRow($domainTld);
        $domainTld->update($auto + ['is_custom_price' => false]);

        Activity::log(
            'domain.pricing.updated',
            'Reset .'.$domainTld->tld.' to automatic pricing.',
            ['domain_tld_id' => $domainTld->id],
        );

        return back()->with('status', '.'.$domainTld->tld.' uses the automatic price again.');
    }
}
