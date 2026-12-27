<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * One search box for staff: customers, orders, invoices, domains, hosting
 * accounts and tickets at the same time.
 */
class SearchController extends Controller
{
    public function index(Request $request): View
    {
        $q = trim((string) $request->query('q', ''));
        $results = null;

        if (mb_strlen($q) >= 2) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $isId = ctype_digit($q);
            $id = $isId ? (int) $q : 0;

            $results = [
                'customers' => User::where(fn ($inner) => $inner
                    ->where('name', 'like', $like)
                    ->orWhere('email', 'like', $like))
                    ->orderBy('name')
                    ->limit(5)
                    ->get(),

                'orders' => Order::with('user')
                    ->where(fn ($inner) => $inner
                        ->where('item_name', 'like', $like)
                        ->orWhere('domain', 'like', $like)
                        ->when($isId, fn ($q2) => $q2->orWhere('id', $id)))
                    ->latest('id')
                    ->limit(5)
                    ->get(),

                'invoices' => Invoice::with('user')
                    ->where(fn ($inner) => $inner
                        ->where('number', 'like', $like)
                        ->orWhere('payment_reference', 'like', $like)
                        ->orWhere('coupon_code', 'like', $like)
                        ->when($isId, fn ($q2) => $q2->orWhere('id', $id)))
                    ->latest('id')
                    ->limit(5)
                    ->get(),

                'domains' => Domain::with('user')
                    ->where('name', 'like', $like)
                    ->latest('id')
                    ->limit(5)
                    ->get(),

                'accounts' => HostingAccount::with('user')
                    ->where(fn ($inner) => $inner
                        ->where('domain', 'like', $like)
                        ->orWhere('username', 'like', $like)
                        ->orWhere('email', 'like', $like))
                    ->latest('id')
                    ->limit(5)
                    ->get(),

                'tickets' => Ticket::with('user')
                    ->where(fn ($inner) => $inner
                        ->where('subject', 'like', $like)
                        ->when($isId, fn ($q2) => $q2->orWhere('id', $id)))
                    ->latest('id')
                    ->limit(5)
                    ->get(),
            ];
        }

        return view('admin.search.index', [
            'q' => $q,
            'results' => $results,
        ]);
    }
}
