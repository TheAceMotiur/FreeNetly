<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\View\View;

class InvoiceController extends Controller
{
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
