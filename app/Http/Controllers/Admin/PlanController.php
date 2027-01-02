<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\HostingPlan;
use App\Models\ServerGroup;
use App\Models\WhmPackage;
use App\Services\PolarClient;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(PolarClient $polar): View
    {
        $plans = HostingPlan::ordered()->withCount('orders')->get();
        $sync = [];

        if ($polar->configured()) {
            try {
                $products = $this->productMap($polar->listProducts());

                foreach ($plans as $plan) {
                    if (filled($plan->polar_product_id)) {
                        $sync[$plan->id] = $this->mismatchFor($plan, $products);
                    }
                }
            } catch (IntegrationException) {
                // Keep the list usable when Polar cannot be reached.
            }
        }

        return view('admin.plans.index', [
            'plans' => $plans,
            'polarSync' => $sync,
        ]);
    }

    public function create(PolarClient $polar): View
    {
        [$products, $error] = $this->polarProducts($polar);

        return view('admin.plans.create', [
            'plan' => new HostingPlan(['is_active' => true, 'sort_order' => 0]),
            'packages' => WhmPackage::whereNull('server_id')->orderBy('name')->get(),
            'serverGroups' => ServerGroup::orderBy('name')->get(),
            'polarConfigured' => $polar->configured(),
            'polarProducts' => $products,
            'polarError' => $error,
        ]);
    }

    public function store(Request $request, PolarClient $polar): RedirectResponse
    {
        $plan = HostingPlan::create($this->validated($request));
        Activity::log('plan.created', 'Created hosting plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

        // A paid plan needs a Polar product so customers can pay for it.
        if ((float) $plan->price > 0 && blank($plan->polar_product_id) && $polar->configured()) {
            try {
                $product = $polar->createProduct($plan->name, (float) $plan->price);
                $id = is_string($product['id'] ?? null) ? $product['id'] : '';

                if ($id !== '') {
                    $plan->update(['polar_product_id' => $id]);
                    Activity::log('plan.polar', 'Created Polar product for plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

                    return redirect()->route('admin.plans.index')
                        ->with('status', 'Plan created. A monthly Polar product was created and linked, so customers can pay for it.');
                }
            } catch (IntegrationException $exception) {
                return redirect()->route('admin.plans.edit', $plan)
                    ->with('status', 'Plan created.')
                    ->with('error', 'Polar could not create the product. '.$exception->getMessage().' Use the button on this page to try again.');
            }
        }

        return redirect()->route('admin.plans.index')->with('status', 'Plan created.');
    }

    public function edit(HostingPlan $plan, PolarClient $polar): View
    {
        [$products, $error] = $this->polarProducts($polar);
        $mismatch = null;

        if ($polar->configured() && filled($plan->polar_product_id)) {
            try {
                $mismatch = $this->mismatchFor($plan, $this->productMap($polar->listProducts()));
            } catch (IntegrationException) {
                $mismatch = null;
            }
        }

        return view('admin.plans.edit', [
            'plan' => $plan,
            'packages' => WhmPackage::whereNull('server_id')->orderBy('name')->get(),
            'serverGroups' => ServerGroup::orderBy('name')->get(),
            'polarConfigured' => $polar->configured(),
            'polarProducts' => $products,
            'polarError' => $error,
            'polarMismatch' => $mismatch,
        ]);
    }

    public function update(Request $request, HostingPlan $plan): RedirectResponse
    {
        $fields = ['name', 'tagline', 'price', 'features', 'whm_package', 'server_group_id', 'polar_product_id', 'is_active', 'sort_order'];
        $old = $plan->only($fields);

        $plan->update($this->validated($request));

        $new = $plan->fresh()->only($fields);

        Activity::log('plan.updated', 'Updated hosting plan "'.$plan->name.'"', ['plan_id' => $plan->id], Activity::changes($old, $new));

        return redirect()->route('admin.plans.index')->with('status', 'Plan updated.');
    }

    public function destroy(HostingPlan $plan): RedirectResponse
    {
        $name = $plan->name;
        $plan->delete();
        Activity::log('plan.deleted', 'Deleted hosting plan "'.$name.'"');

        return redirect()->route('admin.plans.index')->with('status', 'Plan deleted.');
    }

    /**
     * Create a monthly Polar product for this plan and link it.
     */
    public function createPolarProduct(HostingPlan $plan, PolarClient $polar): RedirectResponse
    {
        if (! $polar->configured()) {
            return back()->with('error', 'Connect Polar first in Admin → Integrations.');
        }

        if (trim((string) $plan->polar_product_id) !== '') {
            return back()->with('error', 'This plan is already linked to a Polar product.');
        }

        try {
            $product = $polar->createProduct($plan->name, (float) $plan->price);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Polar could not create the product. '.$exception->getMessage());
        }

        $id = is_string($product['id'] ?? null) ? $product['id'] : '';

        if ($id === '') {
            return back()->with('error', 'Polar did not return a product ID.');
        }

        $plan->update(['polar_product_id' => $id]);
        Activity::log('plan.polar', 'Created Polar product for plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

        return back()->with('status', 'Polar product created and linked to plan '.$plan->name.'.');
    }

    /**
     * Push the plan name and price to its linked Polar product.
     */
    public function syncPolarProduct(HostingPlan $plan, PolarClient $polar): RedirectResponse
    {
        if (! $polar->configured()) {
            return back()->with('error', 'Connect Polar first in Admin → Integrations.');
        }

        $productId = trim((string) $plan->polar_product_id);

        if ($productId === '') {
            return back()->with('error', 'This plan has no Polar product yet. Create one first.');
        }

        try {
            $polar->updateProduct($productId, [
                'name' => $plan->name,
                'prices' => [[
                    'amount_type' => 'fixed',
                    'price_amount' => (int) round(((float) $plan->price) * 100),
                    'price_currency' => 'usd',
                ]],
            ]);
        } catch (IntegrationException $exception) {
            return back()->with('error', 'Polar could not update the product. '.$exception->getMessage());
        }

        Activity::log('plan.polar_synced', 'Polar product updated to match plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

        return back()->with('status', 'Polar product updated to match the plan name and price ($'.number_format((float) $plan->price, 2).'/mo).');
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @return array<string, array{name: string, price: ?float}>
     */
    private function productMap(array $items): array
    {
        $map = [];

        foreach ($items as $item) {
            if (! is_array($item) || ! isset($item['id'])) {
                continue;
            }

            $price = null;
            $prices = $item['prices'] ?? null;

            if (is_array($prices) && isset($prices[0]) && is_array($prices[0]) && isset($prices[0]['price_amount'])) {
                $price = round(((float) $prices[0]['price_amount']) / 100, 2);
            }

            $map[(string) $item['id']] = [
                'name' => (string) ($item['name'] ?? ''),
                'price' => $price,
            ];
        }

        return $map;
    }

    /**
     * @param  array<string, array{name: string, price: ?float}>  $products
     * @return array{linked: bool, in_sync: bool, name: ?string, price: ?float}
     */
    private function mismatchFor(HostingPlan $plan, array $products): array
    {
        $item = $products[trim((string) $plan->polar_product_id)] ?? null;

        if ($item === null) {
            return ['linked' => false, 'in_sync' => false, 'name' => null, 'price' => null];
        }

        $sameName = trim($item['name']) === trim($plan->name);
        $samePrice = $item['price'] !== null && abs($item['price'] - (float) $plan->price) < 0.005;

        return ['linked' => true, 'in_sync' => $sameName && $samePrice, 'name' => $item['name'], 'price' => $item['price']];
    }

    /**
     * Load Polar products for the plan form. Returns [products, error].
     *
     * @return array{0: list<array{id: string, name: string, recurring: bool}>, 1: ?string}
     */
    private function polarProducts(PolarClient $polar): array
    {
        if (! $polar->configured()) {
            return [[], null];
        }

        try {
            $items = $polar->listProducts();
        } catch (IntegrationException $exception) {
            return [[], $exception->getMessage()];
        }

        $products = [];

        foreach ($items as $item) {
            if (is_array($item) && isset($item['id'])) {
                $products[] = [
                    'id' => (string) $item['id'],
                    'name' => (string) ($item['name'] ?? $item['id']),
                    'recurring' => isset($item['recurring_interval']),
                ];
            }
        }

        return [$products, null];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'tagline' => ['nullable', 'string', 'max:160'],
            'price' => ['required', 'numeric', 'min:0', 'max:99999'],
            'features' => ['nullable', 'string', 'max:4000'],
            'whm_package' => ['nullable', 'string', 'max:120'],
            'server_group_id' => ['nullable', 'integer', 'exists:server_groups,id'],
            'polar_product_id' => ['nullable', 'string', 'max:120'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $lines = preg_split('/\r\n|\r|\n/', (string) ($data['features'] ?? '')) ?: [];
        $features = array_values(array_filter(array_map('trim', $lines), fn ($line) => $line !== ''));

        return [
            'name' => $data['name'],
            'tagline' => $data['tagline'] ?? '',
            'price' => $data['price'],
            'features' => $features,
            'whm_package' => trim((string) ($data['whm_package'] ?? '')) ?: null,
            'server_group_id' => $data['server_group_id'] ?? null,
            'polar_product_id' => trim((string) ($data['polar_product_id'] ?? '')) ?: null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
