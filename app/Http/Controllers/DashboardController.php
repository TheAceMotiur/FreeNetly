<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('dashboard', [
            'orders' => $request->user()->orders()->latest()->get(),
            'domains' => $request->user()->domains()->latest()->get(),
        ]);
    }
}
