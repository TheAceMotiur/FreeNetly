<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Invoice;
use App\Models\RefundRequest;
use App\Services\PolarClient;
use App\Support\InvoicePdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function show(Request $request, Invoice $invoice, PolarClient $polar): View
    {
        abort_unless($invoice->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $invoice->load(['user', 'orders']);

        $isOwner = $invoice->user_id === $request->user()->id;
        $openRefund = RefundRequest::where('invoice_id', $invoice->id)
            ->where('type', 'refund')
            ->whereIn('status', ['pending', 'approved'])
            ->latest('id')
            ->first();

        return view('invoices.show', [
            'invoice' => $invoice,
            'polarReady' => $polar->configured() && $polar->productIdFor($invoice) !== null,
            'openRefund' => $openRefund,
            'canRefund' => $isOwner
                && $invoice->status === 'paid'
                && $invoice->paid_at !== null
                && $invoice->paid_at->gte(now()->subDays(30))
                && blank($invoice->credit_note_number)
                && $openRefund === null,
        ]);
    }

    /**
     * Download the invoice as a PDF file.
     */
    public function pdf(Request $request, Invoice $invoice): Response
    {
        abort_unless($invoice->user_id === $request->user()->id || $request->user()->isAdmin(), 403);

        $pdf = InvoicePdf::render($invoice);
        $name = preg_replace('/[^A-Za-z0-9._-]/', '-', $invoice->number) ?: 'invoice';

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="invoice-'.$name.'.pdf"',
        ]);
    }

    /**
     * Start a Polar checkout for an unpaid invoice.
     */
    public function pay(Request $request, Invoice $invoice, PolarClient $polar): RedirectResponse
    {
        abort_unless($invoice->user_id === $request->user()->id, 403);

        if ($invoice->status !== 'unpaid') {
            return back()->with('error', 'Only unpaid invoices can be paid.');
        }

        try {
            $url = $polar->createCheckoutUrl(
                $invoice,
                route('invoices.show', $invoice).'?checkout_id={CHECKOUT_ID}',
                route('invoices.show', $invoice),
            );
        } catch (IntegrationException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return redirect()->away($url);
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
