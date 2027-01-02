<?php

namespace App\Http\Controllers;

use App\Models\HostingAccount;
use App\Models\Order;
use App\Support\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Public showcase of free subdomain sites. A customer lists a site on the
 * showcase from the dashboard (opt-in). Suspended sites never show.
 */
class ShowcaseController extends Controller
{
    public function index(): View
    {
        $sites = Order::query()
            ->where('type', 'hosting')
            ->where('status', 'active')
            ->whereNotNull('domain')
            ->latest('id')
            ->limit(200)
            ->get()
            ->filter(fn (Order $order) => ! empty($order->meta['showcase'])
                && Subdomains::isSubdomain((string) $order->domain))
            ->reject(fn (Order $order) => HostingAccount::query()
                ->whereRaw('lower(domain) = ?', [strtolower((string) $order->domain)])
                ->where('status', 'suspended')
                ->exists())
            ->take(48)
            ->values();

        return view('showcase', [
            'sites' => $sites,
        ]);
    }

    /**
     * List or remove the customer's free subdomain site on the showcase.
     */
    public function toggle(Request $request, Order $order): RedirectResponse
    {
        abort_unless((int) $order->user_id === (int) $request->user()->id, 403);
        abort_unless($order->type === 'hosting' && $order->status === 'active', 404);

        $domain = strtolower((string) $order->domain);

        if (! Subdomains::isSubdomain($domain)) {
            return back()->with('error', 'Only sites on a free subdomain can be listed on the showcase.');
        }

        $meta = is_array($order->meta) ? $order->meta : [];
        $meta['showcase'] = empty($meta['showcase']);

        $order->forceFill(['meta' => $meta])->save();

        return back()->with('status', $meta['showcase']
            ? $domain.' is now listed on the FreeNetly showcase.'
            : $domain.' is removed from the showcase.');
    }
}
