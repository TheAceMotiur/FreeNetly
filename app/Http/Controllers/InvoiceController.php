<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;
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
}
