<?php

namespace App\Http\Controllers;

use App\Models\Announcement;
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
            'hostingAccounts' => $user->hostingAccounts()->latest()->get(),
            'unpaidInvoices' => $user->invoices()->where('status', 'unpaid')->count(),
            'overdueInvoices' => $user->invoices()->where('status', 'unpaid')->whereNotNull('due_date')->whereDate('due_date', '<', today())->count(),
            'openTickets' => $user->tickets()->where('status', '!=', 'closed')->count(),
            'announcements' => Announcement::active()->take(3)->get(),
        ]);
    }
}
