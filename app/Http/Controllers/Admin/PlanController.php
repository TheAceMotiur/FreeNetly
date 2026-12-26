<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\HostingPlan;
use App\Models\WhmPackage;
use App\Support\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PlanController extends Controller
{
    public function index(): View
    {
        return view('admin.plans.index', [
            'plans' => HostingPlan::ordered()->withCount('orders')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.plans.create', [
            'plan' => new HostingPlan(['is_active' => true, 'sort_order' => 0]),
            'packages' => WhmPackage::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = HostingPlan::create($this->validated($request));
        Activity::log('plan.created', 'Created hosting plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

        return redirect()->route('admin.plans.index')->with('status', 'Plan created.');
    }

    public function edit(HostingPlan $plan): View
    {
        return view('admin.plans.edit', [
            'plan' => $plan,
            'packages' => WhmPackage::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, HostingPlan $plan): RedirectResponse
    {
        $plan->update($this->validated($request));
        Activity::log('plan.updated', 'Updated hosting plan "'.$plan->name.'"', ['plan_id' => $plan->id]);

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
            'polar_product_id' => trim((string) ($data['polar_product_id'] ?? '')) ?: null,
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $request->boolean('is_active'),
        ];
    }
}
