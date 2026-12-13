<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Audit;
use App\Services\DiskQuota;
use Illuminate\Http\RedirectResponse;
use RuntimeException;

/**
 * Turn the disk quota on and put the package limit on every site.
 */
class QuotaController extends Controller
{
    public function enable(DiskQuota $quota): RedirectResponse
    {
        try {
            $message = $quota->enable();
        } catch (RuntimeException $exception) {
            report($exception);

            return back()->with('error', 'The disk quota is not on: '.$exception->getMessage());
        }

        Audit::log('quota.enable', 'Turned the disk quota on');

        return back()->with('status', trim($message));
    }

    public function apply(DiskQuota $quota): RedirectResponse
    {
        $applied = 0;
        $failed = 0;

        foreach (User::whereNotNull('package_id')->with('package', 'websites')->get() as $user) {
            try {
                $applied += $quota->applyForAccount($user);
            } catch (RuntimeException $exception) {
                $failed++;
                report($exception);
            }
        }

        Audit::log('quota.apply', 'Applied the disk limit to '.$applied.' site(s)');

        return back()->with(
            'status',
            $applied.' site(s) got the disk limit.'.($failed > 0 ? ' '.$failed.' failed: check the panel log.' : ''),
        );
    }
}
