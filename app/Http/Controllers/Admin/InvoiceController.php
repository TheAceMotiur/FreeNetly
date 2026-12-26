<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, Invoice::STATUSES, true) ? $status : null;

        $invoices = Invoice::with(['user', 'orders'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'status' => $status,
            'counts' => Invoice::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'totals' => [
                'paid' => (float) Invoice::where('status', 'paid')->sum('amount'),
                'unpaid' => (float) Invoice::where('status', 'unpaid')->sum('amount'),
            ],
        ]);
    }

    public function updateStatus(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Invoice::STATUSES)],
        ]);

        $new = $data['status'];

        if ($new === $invoice->status) {
            return back()->with('status', 'Invoice '.$invoice->number.' is already '.$new.'.');
        }

        $invoice->update([
            'status' => $new,
            'paid_at' => $new === 'paid' ? now() : null,
        ]);

        if ($new === 'paid') {
            $invoice->load(['user', 'orders']);
            Notifier::invoicePaid($invoice);

            return back()->with('status', 'Invoice '.$invoice->number.' is marked paid. The customer was notified.');
        }

        return back()->with('status', 'Invoice '.$invoice->number.' is marked unpaid.');
    }
}
