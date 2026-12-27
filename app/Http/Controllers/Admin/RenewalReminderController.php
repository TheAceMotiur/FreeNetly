<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Activity;
use App\Support\Dunning;
use App\Support\RenewalReminders;
use Illuminate\Http\RedirectResponse;

class RenewalReminderController extends Controller
{
    public function send(): RedirectResponse
    {
        $result = RenewalReminders::send();

        Activity::log('renewals.reminded', 'Renewal reminders sent to '.$result['customers'].' customer(s).', $result);

        if ($result['customers'] === 0) {
            return back()->with('status', 'No renewal reminders were sent. No active service expires in the next 14 days, or it was already reminded in the last 14 days.');
        }

        return back()->with('status', 'Renewal reminders sent to '.$result['customers'].' customer(s) for '.$result['items'].' service(s).');
    }

    /**
     * Run the overdue invoice steps now instead of waiting for the daily schedule.
     */
    public function dunning(): RedirectResponse
    {
        $result = Dunning::run();

        Activity::log('invoices.dunning.manual', 'Overdue invoice steps run by hand: '.$result['reminded'].' notice(s), '.$result['suspended'].' suspension(s).', $result);

        if ($result['reminded'] === 0 && $result['suspended'] === 0) {
            return back()->with('status', 'No overdue invoice needs a new notice right now.');
        }

        return back()->with('status', 'Overdue steps are done: '.$result['reminded'].' notice(s) sent, '.$result['suspended'].' service(s) suspended.');
    }
}
