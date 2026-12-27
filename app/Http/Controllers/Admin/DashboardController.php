<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        return view('admin.dashboard', [
            'stats' => [
                'customers' => User::count(),
                'admins' => User::where('is_admin', true)->count(),
                'orders' => Order::count(),
                'pending' => Order::where('status', 'pending')->count(),
                'revenue' => Order::where('status', 'active')->sum('amount'),
                'domains' => Domain::where('status', 'active')->count(),
                'plans' => HostingPlan::where('is_active', true)->count(),
                'open_tickets' => Ticket::where('status', '!=', 'closed')->count(),
                'unpaid_invoices' => Invoice::where('status', 'unpaid')->count(),
                'unpaid_total' => (float) Invoice::where('status', 'unpaid')->sum('amount'),
                'overdue_invoices' => Invoice::where('status', 'unpaid')->whereNotNull('due_date')->whereDate('due_date', '<', today())->count(),
                'paid_pending' => Invoice::where('status', 'paid')->whereHas('orders', fn ($query) => $query->where('status', 'pending'))->count(),
            ],
            'recentOrders' => Order::with('user')->latest()->take(8)->get(),
            'recentCustomers' => User::latest()->take(5)->get(),
            'recentTickets' => Ticket::with('user')->latest()->take(6)->get(),
            'recentUnpaid' => Invoice::with('user')->where('status', 'unpaid')->latest()->take(6)->get(),
        ]);
    }
}
