<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountMail;
use App\Services\Audit;
use App\Services\ResellerLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reseller accounts, shown in the admin panel (WHM side).
 *
 * A reseller is a hosting account that may make its own accounts. The admin
 * gives it a number of accounts and a disk and bandwidth budget.
 */
class ResellerController extends Controller
{
    public function index(): View
    {
        return view('resellers.index', [
            'resellers' => User::where('is_reseller', true)
                ->withCount('subAccounts')
                ->orderBy('domain')
                ->get(),
            'accounts' => User::whereNotNull('domain')
                ->where('is_reseller', false)
                ->where('role', '<>', 'admin')
                ->orderBy('domain')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', 'exists:users,id'],
            'max_accounts' => ['required', 'integer', 'min:1', 'max:1000'],
            'disk_mb' => ['required', 'integer', 'min:100', 'max:10485760'],
            'bandwidth_mb' => ['required', 'integer', 'min:1024', 'max:10485760'],
        ]);

        $account = User::findOrFail($data['account_id']);

        abort_unless($account->domain !== null && ! $account->isAdmin(), 404);

        if ($account->isReseller()) {
            return back()->with('error', 'The account '.$account->domain.' is already a reseller.');
        }

        $account->update([
            'is_reseller' => true,
            'reseller_max_accounts' => $data['max_accounts'],
            'reseller_disk_mb' => $data['disk_mb'],
            'reseller_bandwidth_mb' => $data['bandwidth_mb'],
        ]);

        Audit::log('reseller.create', 'Made account '.$account->domain.' a reseller');

        return redirect()->route('resellers.index')
            ->with('status', 'The account '.$account->domain.' is now a reseller.');
    }

    public function limits(
        Request $request,
        User $reseller,
        ResellerLimits $limits,
        AccountMail $mail,
    ): RedirectResponse {
        abort_unless($reseller->isReseller(), 404);

        $data = $request->validate([
            'max_accounts' => ['required', 'integer', 'min:1', 'max:1000'],
            'disk_mb' => ['required', 'integer', 'min:100', 'max:10485760'],
            'bandwidth_mb' => ['required', 'integer', 'min:1024', 'max:10485760'],
        ]);

        $problem = $limits->limitsError($reseller, (int) $data['max_accounts'], (int) $data['disk_mb'], (int) $data['bandwidth_mb']);

        if ($problem !== null) {
            return back()->with('error', $problem);
        }

        $reseller->update([
            'reseller_max_accounts' => $data['max_accounts'],
            'reseller_disk_mb' => $data['disk_mb'],
            'reseller_bandwidth_mb' => $data['bandwidth_mb'],
        ]);

        $mail->limitsChanged($reseller);
        Audit::log('reseller.limits', 'Changed the limits of reseller '.$reseller->domain);

        return back()->with('status', 'The limits of '.$reseller->domain.' are changed.');
    }

    public function revoke(Request $request, User $reseller): RedirectResponse
    {
        abort_unless($reseller->isReseller(), 404);

        if ($reseller->subAccounts()->exists()) {
            return back()->with('error', 'Remove the accounts of '.$reseller->domain.' first, then take the reseller rights away.');
        }

        $reseller->update([
            'is_reseller' => false,
            'reseller_max_accounts' => null,
            'reseller_disk_mb' => null,
            'reseller_bandwidth_mb' => null,
        ]);

        Audit::log('reseller.revoke', 'Removed the reseller rights of '.$reseller->domain);

        return back()->with('status', 'The account '.$reseller->domain.' is no longer a reseller.');
    }
}
