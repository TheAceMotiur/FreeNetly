<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View
    {
        $user = $request->user();

        return view('dashboard', [
            'orders' => $user->orders()->latest()->get(),
            'domains' => $user->domains()->latest()->get(),
            'unpaidInvoices' => $user->invoices()->where('status', 'unpaid')->count(),
            'openTickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
        ]);
    }
}
