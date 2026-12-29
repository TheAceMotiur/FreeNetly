<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
use App\Models\HostingPlan;
use App\Support\DomainPricing;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'plans' => HostingPlan::active()->get(),
            'tlds' => DomainPricing::highlights(),
            'announcements' => Announcement::active()->take(3)->get(),
        ]);
    }
}
