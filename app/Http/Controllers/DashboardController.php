<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Announcement;
use App\Services\FreeNetlyClient;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, FreeNetlyClient $freenetly): View
    {
        $user = $request->user();
        $hostingAccounts = $user->hostingAccounts()->latest()->get();

        // Refresh the disk column from the panel so the dashboard shows live usage.
        if ($hostingAccounts->isNotEmpty() && $freenetly->configured()) {
            try {
                $usage = $freenetly->diskUsage(
                    $hostingAccounts->pluck('username')->filter()->unique()->values()->all()
                );
                $packageLimits = null;

                foreach ($hostingAccounts as $account) {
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
                        $packageLimits ??= $freenetly->packageDiskLimits();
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

        return view('dashboard', [
            'orders' => $user->orders()->latest()->get(),
            'domains' => $user->domains()->latest()->get(),
            'hostingAccounts' => $hostingAccounts,
            'unpaidInvoices' => $user->invoices()->where('status', 'unpaid')->count(),
            'overdueInvoices' => $user->invoices()->where('status', 'unpaid')->whereNotNull('due_date')->whereDate('due_date', '<', today())->count(),
            'openTickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
            'announcements' => Announcement::active()->take(3)->get(),
        ]);
    }
}
