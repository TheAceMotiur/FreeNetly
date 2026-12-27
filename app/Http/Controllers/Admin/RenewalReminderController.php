<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Activity;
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
}
