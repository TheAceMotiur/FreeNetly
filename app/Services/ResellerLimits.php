<?php

namespace App\Services;

use App\Models\HostingPackage;
use App\Models\User;

/**
 * Checks the reseller limits before an account or a package changes.
 */
class ResellerLimits
{
    /**
     * The reason a reseller cannot make one more account with this package.
     */
    public function newAccountError(User $reseller, HostingPackage $package): ?string
    {
        if (! $reseller->isReseller()) {
            return 'This account is not a reseller.';
        }

        if (! $package->reseller_allowed) {
            return 'The package '.$package->name.' is not open to resellers.';
        }

        $used = $reseller->subAccounts()->count();

        if ($used >= (int) $reseller->reseller_max_accounts) {
            return 'Your reseller limit of '.$reseller->reseller_max_accounts.' accounts is used up.';
        }

        if ($reseller->resellerDiskUsedMb() + $package->disk_mb > (int) $reseller->reseller_disk_mb) {
            return 'The disk budget of your reseller account is not enough for the package '.$package->name.'.';
        }

        if ($reseller->resellerBandwidthUsedMb() + $package->bandwidth_mb > (int) $reseller->reseller_bandwidth_mb) {
            return 'The bandwidth budget of your reseller account is not enough for the package '.$package->name.'.';
        }

        return null;
    }

    /**
     * The reason a new limit set is below what the reseller already uses.
     */
    public function limitsError(User $reseller, int $maxAccounts, int $diskMb, int $bandwidthMb): ?string
    {
        $usedAccounts = $reseller->subAccounts()->count();

        if ($maxAccounts < $usedAccounts) {
            return 'The reseller already has '.$usedAccounts.' accounts. The account limit cannot be lower than that.';
        }

        $usedDisk = $reseller->resellerDiskUsedMb();

        if ($diskMb < $usedDisk) {
            return 'The reseller already uses '.number_format($usedDisk / 1024, 1).' GB of disk. The disk budget cannot be lower than that.';
        }

        $usedBandwidth = $reseller->resellerBandwidthUsedMb();

        if ($bandwidthMb < $usedBandwidth) {
            return 'The reseller already uses '.number_format($usedBandwidth / 1024, 0).' GB of bandwidth. The bandwidth budget cannot be lower than that.';
        }

        return null;
    }

    /**
     * The reason this account cannot move to another package.
     */
    public function packageChangeError(User $account, HostingPackage $package): ?string
    {
        $reseller = $account->reseller;

        // A direct account belongs to no reseller. The admin may use any package.
        if ($reseller === null) {
            return null;
        }

        if (! $package->reseller_allowed) {
            return 'The package '.$package->name.' is not open to resellers.';
        }

        $siblings = $reseller->subAccounts()
            ->whereKeyNot($account->id)
            ->with('package')
            ->get();

        $usedDisk = (int) $siblings->sum(fn (User $sub) => $sub->package?->disk_mb ?? 0);

        if ($usedDisk + $package->disk_mb > (int) $reseller->reseller_disk_mb) {
            return 'The disk budget of the reseller '.$reseller->domain.' is not enough for the package '.$package->name.'.';
        }

        $usedBandwidth = (int) $siblings->sum(fn (User $sub) => $sub->package?->bandwidth_mb ?? 0);

        if ($usedBandwidth + $package->bandwidth_mb > (int) $reseller->reseller_bandwidth_mb) {
            return 'The bandwidth budget of the reseller '.$reseller->domain.' is not enough for the package '.$package->name.'.';
        }

        return null;
    }

    /**
     * How many accounts a reseller made.
     */
    public function usedAccounts(User $reseller): int
    {
        return $reseller->subAccounts()->count();
    }

    public function remainingAccounts(User $reseller): int
    {
        return max(0, (int) $reseller->reseller_max_accounts - $this->usedAccounts($reseller));
    }

    public function remainingDiskMb(User $reseller): int
    {
        return max(0, (int) $reseller->reseller_disk_mb - $reseller->resellerDiskUsedMb());
    }

    public function remainingBandwidthMb(User $reseller): int
    {
        return max(0, (int) $reseller->reseller_bandwidth_mb - $reseller->resellerBandwidthUsedMb());
    }
}
