<?php

namespace App\Http\Controllers;

use App\Models\HostingPlan;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function index(): View
    {
        return view('home', [
            'plans' => HostingPlan::active()->get(),
            'tlds' => config('domains.tlds'),
        ]);
    }
}
