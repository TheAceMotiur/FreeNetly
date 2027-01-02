<?php

namespace App\Http\Controllers\Admin;

use App\Exceptions\IntegrationException;
use App\Http\Controllers\Controller;
use App\Models\HostingAccount;
use App\Models\Order;
use App\Models\SubdomainReport;
use App\Services\FreeNetlyClient;
use App\Support\Activity;
use App\Support\Subdomains;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Admin free subdomain list with abuse actions (suspend or remove a site)
 * and the abuse reports from the public report form.
 */
class SubdomainController extends Controller
{
    public function index(): View
    {
        $orders = Subdomains::ordersQuery()->with('user')->latest('id')->paginate(25);

        $accounts = HostingAccount::whereIn('domain', $orders->getCollection()->pluck('domain'))
            ->get()
            ->keyBy(fn (HostingAccount $account) => strtolower((string) $account->domain));

        return view('admin.subdomains.index', [
            'orders' => $orders,
            'accounts' => $accounts,
            'reports' => SubdomainReport::latest('id')->limit(50)->get(),
            'openReports' => SubdomainReport::where('status', 'open')->count(),
        ]);
    }

    public function suspend(Order $order): RedirectResponse
    {
        abort_unless(Subdomains::isSubdomain((string) $order->domain), 404);

        $account = $this->accountFor($order);

        if (! $account) {
            return back()->with('error', 'No hosting account is linked to '.$order->domain.' yet.');
        }

        $client = FreeNetlyClient::forAccount($account);

        if ($client->configured() && trim((string) $account->remote_id) !== '') {
            try {
                $client->suspendAccount($account->remote_id);
            } catch (IntegrationException $exception) {
                return back()->with('error', $exception->getMessage());
            }
        }

        $account->update([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspend_reason' => 'Suspended by admin for a subdomain abuse review.',
        ]);

        Activity::log('subdomain.suspended', 'Hosting account '.$account->domain.' is suspended (subdomain abuse review).', [
            'account_id' => $account->id,
            'order_id' => $order->id,
        ]);

        return back()->with('status', $account->domain.' is suspended. Resume it on the hosting account page when the review is done.');
    }

    public function remove(Order $order): RedirectResponse
    {
        abort_unless(Subdomains::isSubdomain((string) $order->domain), 404);

        $domain = strtolower(trim((string) $order->domain));
        $account = $this->accountFor($order);

        if ($account) {
            $client = FreeNetlyClient::forAccount($account);

            if ($client->configured() && trim((string) $account->remote_id) !== '') {
                try {
                    $client->terminateAccount($account->remote_id, false);
                } catch (IntegrationException $exception) {
                    return back()->with('error', $exception->getMessage());
                }
            }

            $account->delete();
        }

        Order::whereRaw('lower(domain) = ?', [$domain])
            ->where('type', 'hosting')
            ->where('status', '!=', 'cancelled')
            ->update(['status' => 'cancelled']);

        SubdomainReport::whereRaw('lower(domain) = ?', [$domain])
            ->where('status', 'open')
            ->update(['status' => 'resolved', 'resolved_at' => now()]);

        Activity::log('subdomain.removed_by_admin', 'Free subdomain '.$domain.' is removed by an admin. The name is free again.', [
            'order_id' => $order->id,
        ]);

        return back()->with('status', $domain.' is removed. The order is cancelled and the name is free again.');
    }

    public function resolveReport(SubdomainReport $report): RedirectResponse
    {
        $report->update(['status' => 'resolved', 'resolved_at' => now()]);

        Activity::log('subdomain.report_resolved', 'Abuse report for '.$report->domain.' is marked as resolved.', [
            'report_id' => $report->id,
        ]);

        return back()->with('status', 'Report for '.$report->domain.' is marked as resolved.');
    }

    private function accountFor(Order $order): ?HostingAccount
    {
        return HostingAccount::whereRaw('lower(domain) = ?', [strtolower(trim((string) $order->domain))])->first();
    }
}
