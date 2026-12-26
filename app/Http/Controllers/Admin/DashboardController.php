<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Order;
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
            ],
            'recentOrders' => Order::with('user')->latest()->take(8)->get(),
            'recentCustomers' => User::latest()->take(5)->get(),
        ]);
    }
}
