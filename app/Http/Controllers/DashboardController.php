<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Announcement;
use App\Models\DomainTransfer;
use App\Models\HostingPlan;
use App\Models\Order;
use App\Models\User;
use App\Services\FreeNetlyClient;
use App\Support\Credit;
use App\Support\HostingAccountSync;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FreeNetlyClient $freenetly): View
    {
        $user = $request->user();

        // Take the real panel username again before the accounts are shown.
        if ($freenetly->configured() && $user->hostingAccounts()->exists()) {
            HostingAccountSync::usernames($freenetly, $user->id);
        }

        $hostingAccounts = $user->hostingAccounts()->latest()->get();

        // Refresh the disk column from the panels so the dashboard shows live usage.
        if ($hostingAccounts->isNotEmpty()) {
            foreach ($hostingAccounts->groupBy(fn ($account) => (string) ($account->server_id ?? '')) as $groupAccounts) {
                $client = FreeNetlyClient::forAccount($groupAccounts->first());

                if (! $client->configured()) {
                    continue;
                }

                try {
                    $usage = $client->diskUsage(
                        $groupAccounts->pluck('username')->filter()->unique()->values()->all()
                    );
                    $packageLimits = null;

                    foreach ($groupAccounts as $account) {
                        $row = null;

                        foreach ([$account->remote_id, $account->username, $account->domain] as $key) {
                            $key = strtolower(trim((string) $key));

                            if ($key !== '' && isset($usage[$key])) {
                                $row = $usage[$key];

                                break;
                            }
                        }

                        if ($row === null) {
                            continue;
                        }

                        $diskUsed = $row['disk_used'] !== '' ? $row['disk_used'] : null;
                        $diskLimit = $row['disk_limit'] !== '' ? $row['disk_limit'] : null;

                        // The panel can return no limit for an account whose package
                        // was fixed later. Read the real limit from the package list.
                        if ($diskLimit === null && trim((string) $account->package) !== '') {
                            $packageLimits ??= $client->packageDiskLimits();
                            $diskLimit = $packageLimits[strtolower(trim((string) $account->package))] ?? null;
                        }

                        if ($account->disk_used !== $diskUsed || $account->disk_limit !== $diskLimit) {
                            $account->forceFill([
                                'disk_used' => $diskUsed,
                                'disk_limit' => $diskLimit,
                                'last_synced_at' => now(),
                            ])->save();
                        }
                    }
                } catch (IntegrationException) {
                    // Keep the last saved disk values when the panel cannot be reached.
                }
            }
        }

        $soon = now()->addDays(14)->endOfDay();

        $orders = $user->orders()->latest()->get();
        $domains = $user->domains()->latest()->get();

        // Free plans do not renew and do not include email boxes.
        $freePlans = HostingPlan::where('price', '<=', 0)->get(['id', 'whm_package']);
        $freePlanIds = $freePlans->pluck('id')->map(fn ($id) => (int) $id)->all();
        $freePackages = $freePlans->pluck('whm_package')->filter()
            ->map(fn ($name) => strtolower(trim((string) $name)))->values()->all();

        $expiringOrders = $orders
            ->filter(fn (Order $order) => $order->type === 'hosting'
                && $order->status === 'active'
                && empty($order->meta['renewal'])
                && ! in_array((int) $order->hosting_plan_id, $freePlanIds, true)
                && $order->renews_at !== null
                && $order->renews_at->between(today(), $soon))
            ->values();

        $expiringDomains = $domains
            ->filter(fn ($domain) => $domain->status === 'active'
                && $domain->expires_at !== null
                && $domain->expires_at->between(today(), $soon))
            ->values();

        // The customer login page of the panel, for the login help note.
        $panelUrl = '';
        $loginClient = $hostingAccounts->isNotEmpty() ? FreeNetlyClient::forAccount($hostingAccounts->first()) : $freenetly;

        if ($loginClient->configured()) {
            $host = parse_url($loginClient->baseUrl(), PHP_URL_HOST);
            $panelUrl = is_string($host) && $host !== '' ? 'https://'.$host.':2083' : '';
        }

        // The Free plan is ad supported. Paid plans hide ads for the customer.
        $freeUserPitch = \App\Support\Ads::isFreePlanUser($user);
        $freeUpgradeOrder = $freeUserPitch
            ? $orders->first(fn (Order $order) => $order->type === 'hosting'
                && $order->status === 'active'
                && empty($order->meta['renewal'])
                && in_array((int) $order->hosting_plan_id, $freePlanIds, true))
            : null;

        return view('dashboard', [
            'orders' => $orders,
            'freeUserPitch' => $freeUserPitch,
            'freeUpgradeOrder' => $freeUpgradeOrder,
            'panelUrl' => $panelUrl,
            'domains' => $domains,
            'hostingAccounts' => $hostingAccounts,
            'unpaidInvoices' => $user->invoices()->where('status', 'unpaid')->count(),
            'overdueInvoices' => $user->invoices()->where('status', 'unpaid')->whereNotNull('due_date')->whereDate('due_date', '<', today())->count(),
            'openTickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
            'announcements' => Announcement::active()->take(3)->get(),
            'expiringOrders' => $expiringOrders,
            'expiringDomains' => $expiringDomains,
            'freePlanIds' => $freePlanIds,
            'freePackages' => $freePackages,
            'referrals' => User::where('referred_by', $user->id)->count(),
            'referralLink' => $user->referral_code ? route('register', ['ref' => $user->referral_code]) : null,
            'autoRenewResult' => $request->query('auto_renew'),
            'creditBalance' => Credit::balance($user),
            'creditHistory' => $user->creditTransactions()->latest('id')->limit(5)->get(),
            'refundRequests' => $user->refundRequests()->with(['invoice', 'order'])->latest('id')->limit(10)->get(),
            'retentionOffers' => $this->retentionOffers($user),
            'transfers' => DomainTransfer::where('user_id', $user->id)->latest('id')->limit(10)->get(),
        ]);
    }

    /**
     * Save offers for pending cancel requests, keyed by refund request id.
     *
     * @return array<int, array{percent: int, amount: float, item: string}>
     */
    private function retentionOffers(User $user): array
    {
        $offers = [];

        $requests = $user->refundRequests()
            ->with('order')
            ->where('type', 'cancel')
            ->where('status', 'pending')
            ->get();

        foreach ($requests as $refund) {
            $order = $refund->order;

            if (! $order || $order->status !== 'active') {
                continue;
            }

            $offer = RefundController::offerAmount((float) $order->amount);

            if ($offer !== null) {
                $offers[$refund->id] = $offer + ['item' => $order->item_name];
            }
        }

        return $offers;
    }
}
