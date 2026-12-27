<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AbandonedCart;
use App\Models\Coupon;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\OfferView;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketFeedback;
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

        // Support quality: first staff reply time, time to close, and customer ratings.
        $supportTickets = Ticket::with(['messages' => fn ($q) => $q->where('is_staff', true)->where('is_internal', false)->orderBy('id')])
            ->get(['id', 'created_at', 'closed_at']);

        $replyHours = [];
        $closeHours = [];

        foreach ($supportTickets as $ticket) {
            $first = $ticket->messages->first();

            if ($first && $first->created_at) {
                $replyHours[] = max(0.0, $ticket->created_at->diffInMinutes($first->created_at) / 60);
            }

            if ($ticket->closed_at) {
                $closeHours[] = max(0.0, $ticket->created_at->diffInMinutes($ticket->closed_at) / 60);
            }
        }

        $feedback = TicketFeedback::with('ticket:id,subject')->latest('id')->get();

        $support = [
            'avg_first_reply' => $replyHours !== [] ? round(array_sum($replyHours) / count($replyHours), 1) : null,
            'avg_close' => $closeHours !== [] ? round(array_sum($closeHours) / count($closeHours), 1) : null,
            'rated' => $feedback->count(),
            'avg_rating' => $feedback->isNotEmpty() ? round((float) $feedback->avg('rating'), 2) : null,
            'recent' => $feedback->take(6),
        ];

        $referralCoupons = Coupon::where('code', 'like', 'REF-%')->get(['id', 'used_count']);

        $growth = [
            'referrals_rewarded' => User::whereNotNull('referral_rewarded_at')->count(),
            'referral_coupons' => $referralCoupons->count(),
            'referral_coupons_used' => $referralCoupons->where('used_count', '>', 0)->count(),
            'carts_saved' => AbandonedCart::count(),
            'carts_reminded' => AbandonedCart::whereNotNull('reminded_at')->count(),
            'carts_restored' => AbandonedCart::whereNotNull('restored_at')->count(),
            'carts_converted' => AbandonedCart::whereNotNull('converted_at')->count(),
            'offer_views' => OfferView::count(),
            'top_offers' => OfferView::selectRaw('code, count(*) as total')->groupBy('code')->orderByDesc('total')->take(5)->get(),
        ];

        return view('admin.reports.index', [
            'support' => $support,
            'growth' => $growth,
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
