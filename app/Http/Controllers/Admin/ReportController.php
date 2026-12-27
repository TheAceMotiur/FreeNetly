<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function index(): View
    {
        $start = now()->startOfMonth()->subMonths(5);
        $keys = [];

        for ($i = 0; $i < 6; $i++) {
            $keys[] = $start->copy()->addMonths($i)->format('Y-m');
        }

        $labels = array_map(fn ($key) => Carbon::createFromFormat('!Y-m', $key)->format('M Y'), $keys);

        $empty = array_fill_keys($keys, 0.0);

        $revenue = $empty;
        $orders = $empty;
        $customers = $empty;

        Invoice::where('status', 'paid')->whereNotNull('paid_at')->where('paid_at', '>=', $start)
            ->get(['amount', 'paid_at'])
            ->each(function ($invoice) use (&$revenue) {
                $key = $invoice->paid_at->format('Y-m');

                if (array_key_exists($key, $revenue)) {
                    $revenue[$key] += (float) $invoice->amount;
                }
            });

        Order::where('created_at', '>=', $start)->get(['created_at'])
            ->each(function ($order) use (&$orders) {
                $key = $order->created_at->format('Y-m');

                if (array_key_exists($key, $orders)) {
                    $orders[$key] += 1;
                }
            });

        User::where('created_at', '>=', $start)->get(['created_at'])
            ->each(function ($user) use (&$customers) {
                $key = $user->created_at->format('Y-m');

                if (array_key_exists($key, $customers)) {
                    $customers[$key] += 1;
                }
            });

        $paid = (float) Invoice::where('status', 'paid')->sum('amount');
        $unpaid = (float) Invoice::where('status', 'unpaid')->sum('amount');

        $promoCodes = Invoice::whereNotNull('coupon_code')->where('coupon_code', '!=', '')
            ->where('status', '!=', 'cancelled')
            ->get(['coupon_code', 'status', 'amount', 'discount'])
            ->groupBy('coupon_code')
            ->map(fn ($rows, $code) => [
                'code' => (string) $code,
                'invoices' => $rows->count(),
                'paid' => $rows->where('status', 'paid')->count(),
                'discount' => round((float) $rows->sum('discount'), 2),
                'revenue' => round((float) $rows->where('status', 'paid')->sum('amount'), 2),
            ])
            ->sortByDesc('discount')
            ->values();

        return view('admin.reports.index', [
            'months' => array_map(fn ($key, $label) => [
                'key' => $key,
                'label' => $label,
                'revenue' => round($revenue[$key], 2),
                'orders' => (int) $orders[$key],
                'customers' => (int) $customers[$key],
            ], $keys, $labels),
            'totals' => [
                'paid' => $paid,
                'unpaid' => $unpaid,
                'active_order_value' => (float) Order::where('status', 'active')->sum('amount'),
                'orders' => Order::count(),
                'pending_orders' => Order::where('status', 'pending')->count(),
                'customers' => User::where('is_admin', false)->count(),
                'domains_active' => Domain::where('status', 'active')->count(),
                'domains_reserved' => Domain::where('status', 'pending')->count(),
                'tickets_open' => Ticket::where('status', 'open')->count(),
                'tickets_answered' => Ticket::where('status', 'answered')->count(),
                'tickets_closed' => Ticket::where('status', 'closed')->count(),
                'promo_discount' => round((float) $promoCodes->sum('discount'), 2),
                'promo_revenue' => round((float) $promoCodes->sum('revenue'), 2),
            ],
            'orderStatus' => Order::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'orderTypes' => Order::selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
            'topPlans' => HostingPlan::withCount('orders')->orderByDesc('orders_count')->take(5)->get(),
            'tlds' => Domain::selectRaw('tld, count(*) as total')->groupBy('tld')->orderByDesc('total')->get(),
            'promoCodes' => $promoCodes,
        ]);
    }
}
