<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Services\FreeNetlyClient;
use App\Support\Activity;
use App\Support\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Customer actions for the domain of a hosting account:
 * rename a free subdomain, move from a free subdomain to an own domain
 * (or the other way), and remove a free subdomain for good.
 */
class SubdomainController extends Controller
{
    public function edit(Request $request, HostingAccount $account): View
    {
        $this->own($request, $account);

        return view('hosting.domain', [
            'account' => $account,
            'order' => $this->orderFor($account),
            'bases' => Subdomains::bases(),
            'isSubdomain' => Subdomains::isSubdomain((string) $account->domain),
        ]);
    }

    public function update(Request $request, HostingAccount $account): RedirectResponse
    {
        $this->own($request, $account);

        $data = $request->validate([
            'subdomain' => ['nullable', 'string', 'max:63'],
            'subdomain_base' => ['nullable', 'string', 'max:253'],
            'domain' => ['nullable', 'string', 'max:253'],
        ]);

        $order = $this->orderFor($account);
        $label = strtolower(trim((string) ($data['subdomain'] ?? '')));
        $custom = strtolower(trim((string) ($data['domain'] ?? '')));
        $custom = preg_replace('/^www\./', '', $custom) ?? $custom;
        $old = strtolower(trim((string) $account->domain));
        $isSubdomain = false;

        if ($label !== '') {
            $result = Subdomains::check($label, (string) ($data['subdomain_base'] ?? ''), $order?->id);

            if (! $result['ok']) {
                return back()->withInput()->with('error', $result['message']);
            }

            $target = $result['domain'];
            $isSubdomain = true;
        } elseif ($custom !== '') {
            if (preg_match('/^(?!-)[a-z0-9-]{1,63}(?<!-)(?:\.[a-z0-9-]{1,63})+$/', $custom) !== 1) {
                return back()->withInput()->with('error', 'Enter a domain like yourname.com, or use the free subdomain fields.');
            }

            if (Subdomains::isSubdomain($custom)) {
                return back()->withInput()->with('error', 'To use a free subdomain, enter the name in the free subdomain fields.');
            }

            $taken = Order::whereRaw('lower(domain) = ?', [$custom])
                ->where('status', '!=', 'cancelled')
                ->when($order, fn ($query) => $query->where('id', '!=', $order->id))
                ->exists()
                || HostingAccount::whereRaw('lower(domain) = ?', [$custom])->where('id', '!=', $account->id)->exists()
                || Domain::whereRaw('lower(name) = ?', [$custom])->exists();

            if ($taken) {
                return back()->withInput()->with('error', $custom.' is already taken. Try another domain.');
            }

            $target = $custom;
        } else {
            return back()->withInput()->with('error', 'Enter a free subdomain name or your own domain.');
        }

        if ($target === $old) {
            return back()->with('status', 'Your hosting domain is already '.$target.'.');
        }

        if ($isSubdomain) {
            $plan = $order?->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
            $limit = Subdomains::limitFor($plan);

            if (! Subdomains::hasRoom((int) $account->user_id, $plan, $order?->id)) {
                return back()->withInput()->with('error', 'Your account can have '.$limit.' free subdomain'.($limit === 1 ? '' : 's').' at a time. Use your own domain instead.');
            }
        }

        // The panel account must point to the new domain before we save it here.
        $client = FreeNetlyClient::forAccount($account);
        $panelUpdated = false;

        if ($client->configured() && trim((string) $account->remote_id) !== '') {
            try {
                $client->changeDomain($account->remote_id, $target);
                $panelUpdated = true;
            } catch (IntegrationException $exception) {
                return back()->withInput()->with('error', 'The domain is not changed: '.$exception->getMessage());
            }
        }

        $account->update(['domain' => $target, 'last_synced_at' => now()]);

        if ($order) {
            $meta = $order->meta ?? [];

            if ($isSubdomain) {
                $meta['subdomain'] = true;
            } else {
                unset($meta['subdomain']);
            }

            $order->update(['domain' => $target, 'meta' => $meta]);
        }

        Activity::log('subdomain.domain_changed', 'Hosting domain for account '.$account->id.' changed from '.$old.' to '.$target.'.', [
            'account_id' => $account->id,
            'old' => $old,
            'new' => $target,
        ]);

        $note = $panelUpdated ? '' : ' The panel is not connected here, so an admin must change the domain on the panel.';

        return redirect()->route('hosting.domain.edit', $account)->with('status', 'Your hosting domain is now '.$target.'.'.$note);
    }

    public function remove(Request $request, HostingAccount $account): RedirectResponse
    {
        $this->own($request, $account);

        $domain = strtolower(trim((string) $account->domain));

        if (! Subdomains::isSubdomain($domain)) {
            return back()->with('error', 'Only free subdomains can be removed here. Your own domain is not changed.');
        }

        $client = FreeNetlyClient::forAccount($account);

        if ($client->configured() && trim((string) $account->remote_id) !== '') {
            try {
                $client->terminateAccount($account->remote_id, false);
            } catch (IntegrationException $exception) {
                return back()->with('error', 'The free subdomain is not removed: '.$exception->getMessage());
            }
        }

        Order::where('user_id', $account->user_id)
            ->where('type', 'hosting')
            ->where('status', '!=', 'cancelled')
            ->whereRaw('lower(domain) = ?', [$domain])
            ->update(['status' => 'cancelled']);

        $account->delete();

        Activity::log('subdomain.removed', 'Free subdomain '.$domain.' is removed by the customer.', ['domain' => $domain]);

        return redirect()->route('dashboard')->with('status', 'The free subdomain '.$domain.' is removed. The name is free again.');
    }

    private function own(Request $request, HostingAccount $account): void
    {
        abort_unless((int) $account->user_id === (int) $request->user()->id, 403);
    }

    private function orderFor(HostingAccount $account): ?Order
    {
        return Order::where('user_id', $account->user_id)
            ->where('type', 'hosting')
            ->where('status', '!=', 'cancelled')
            ->whereRaw('lower(domain) = ?', [strtolower(trim((string) $account->domain))])
            ->latest('id')
            ->first();
    }
}
