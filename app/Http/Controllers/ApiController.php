<?php

namespace App\Http\Controllers;

use App\Models\Domain;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Read-only JSON API for customers. Only the records of the key owner are
 * returned.
 */
class ApiController extends Controller
{
    public function me(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'credit_balance' => (float) $user->credit_balance,
            ],
        ]);
    }

    public function domains(Request $request): JsonResponse
    {
        $domains = Domain::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(200)
            ->get()
            ->map(fn (Domain $domain) => [
                'name' => $domain->name,
                'tld' => $domain->tld,
                'status' => $domain->status,
                'expires_at' => $domain->expires_at?->toDateString(),
            ]);

        return response()->json(['data' => $domains]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $invoices = Invoice::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (Invoice $invoice) => [
                'number' => $invoice->number,
                'status' => $invoice->status,
                'amount' => (float) $invoice->amount,
                'due_date' => $invoice->due_date?->toDateString(),
                'paid_at' => $invoice->paid_at?->toDateTimeString(),
            ]);

        return response()->json(['data' => $invoices]);
    }

    public function hostingAccounts(Request $request): JsonResponse
    {
        $accounts = HostingAccount::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (HostingAccount $account) => [
                'domain' => $account->domain,
                'username' => $account->username,
                'package' => $account->package,
                'status' => $account->status,
                'disk_used' => $account->disk_used,
                'disk_limit' => $account->disk_limit,
            ]);

        return response()->json(['data' => $accounts]);
    }

    public function orders(Request $request): JsonResponse
    {
        $orders = Order::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(100)
            ->get()
            ->map(fn (Order $order) => [
                'id' => $order->id,
                'type' => $order->type,
                'item_name' => $order->item_name,
                'domain' => $order->domain,
                'amount' => (float) $order->amount,
                'status' => $order->status,
                'renews_at' => $order->renews_at?->toDateTimeString(),
            ]);

        return response()->json(['data' => $orders]);
    }

    public function tickets(Request $request): JsonResponse
    {
        $tickets = Ticket::where('user_id', $request->user()->id)
            ->latest('id')
            ->limit(50)
            ->get()
            ->map(fn (Ticket $ticket) => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'status' => $ticket->status,
                'priority' => $ticket->priority,
                'created_at' => $ticket->created_at?->toDateTimeString(),
            ]);

        return response()->json(['data' => $tickets]);
    }
}
