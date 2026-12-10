<?php

namespace App\Http\Controllers;

use App\Models\Website;
use App\Services\Monitor;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * One page of CPU, memory and disk points for a site, plus the busiest sites
 * of the account.
 */
class WebsitePerformanceController extends Controller
{
    public function __invoke(Request $request, Website $website, Monitor $monitor): Response
    {
        abort_unless($website->isVisibleTo($this->currentUser($request)), 403);

        $days = max(1, min(90, (int) $request->query('days', 7)));

        return Inertia::render('websites/Performance', [
            'website' => ['id' => $website->id, 'domain' => $website->domain],
            'days' => $days,
            'series' => $monitor->series($website, $days),
            'topSites' => $monitor->topSites($this->currentUser($request)),
        ]);
    }
}
