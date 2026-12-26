<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function show(Request $request, Invoice $invoice): View
    {
        abort_unless($invoice->user_id === $request->user()->id || $request->user()->is_admin, 403);

        $invoice->load(['user', 'orders']);

        return view('invoices.show', [
            'invoice' => $invoice,
        ]);
    }

    public function index(Request $request): View
    {
        $invoices = $request->user()->invoices()->with('orders')->latest()->paginate(15);

        return view('invoices.index', [
            'invoices' => $invoices,
            'unpaidTotal' => (float) Invoice::where('user_id', $request->user()->id)->where('status', 'unpaid')->sum('amount'),
            'paidTotal' => (float) Invoice::where('user_id', $request->user()->id)->where('status', 'paid')->sum('amount'),
        ]);
    }

    public function cancel(Request $request, Invoice $invoice): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);

        if ($invoice->status !== 'unpaid') {
            return back()->with('error', 'Only unpaid invoices can be cancelled.');
        }

        DB::transaction(function () use ($invoice) {
            $invoice->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $invoice->cancelPending();
        });

        return back()->with('status', 'Invoice '.$invoice->number.' is cancelled. Pending orders on it are cancelled too.');
    }
}
