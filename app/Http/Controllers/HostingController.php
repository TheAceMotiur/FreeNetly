<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\HostingPlan;
use App\Models\Order;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HostingController extends Controller
{
    public function index(Request $request): View
    {
        return view('hosting.index', [
            'plans' => HostingPlan::active()->get(),
            'addons' => Addon::active()->get(),
            'isFreeUser' => \App\Support\Ads::isFreePlanUser($request->user()),
        ]);
    }

    public function order(Request $request, HostingPlan $plan): RedirectResponse
    {
        abort_unless($plan->is_active, 404);

        $data = $request->validate([
            'domain' => ['required', 'string', 'max:253', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)(\.[a-z0-9-]{1,63})+$/i'],
        ], [
            'domain.required' => 'Enter the domain for this hosting plan, for example yourname.com.',
            'domain.regex' => 'Enter a domain like yourname.com (letters, numbers and hyphens only).',
        ]);

        $domain = strtolower(preg_replace('/^www\./i', '', trim($data['domain'])) ?? trim($data['domain']));

        Order::create([
            'user_id' => $request->user()->id,
            'hosting_plan_id' => $plan->id,
            'type' => 'hosting',
            'item_name' => $plan->name.' hosting',
            'domain' => $domain,
            'amount' => $plan->price,
            'status' => 'pending',
            'meta' => ['billing' => 'monthly'],
        ]);

        return redirect()->route('dashboard')->with('status', $plan->name.' hosting for '.$domain.' is added to your orders. It is waiting for confirmation.');
    }
}
