<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Support\Notifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status');
        $status = in_array($status, Invoice::STATUSES, true) ? $status : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $invoices = Invoice::with(['user', 'orders'])
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($q !== '', function ($query) use ($q, $like) {
                $query->where(function ($inner) use ($q, $like) {
                    $inner->where('number', 'like', $like)
                        ->orWhere('coupon_code', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('orders', fn ($order) => $order->where('item_name', 'like', $like)->orWhere('domain', 'like', $like));

                    if (ctype_digit($q)) {
                        $inner->orWhere('id', (int) $q);
                    }
                });
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'status' => $status,
            'q' => $q,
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

        DB::transaction(function () use ($invoice, $new) {
            $invoice->update([
                'status' => $new,
                'paid_at' => $new === 'paid' ? now() : null,
                'cancelled_at' => $new === 'cancelled' ? now() : null,
            ]);

            if ($new === 'cancelled') {
                $invoice->cancelPending();
            }
        });

        if ($new === 'paid') {
            $invoice->load(['user', 'orders']);
            Notifier::invoicePaid($invoice);

            return back()->with('status', 'Invoice '.$invoice->number.' is marked paid. The customer was notified.');
        }

        if ($new === 'cancelled') {
            return back()->with('status', 'Invoice '.$invoice->number.' is cancelled. Pending orders on it are cancelled too.');
        }

        return back()->with('status', 'Invoice '.$invoice->number.' is marked unpaid.');
    }

    public function remind(Invoice $invoice): RedirectResponse
    {
        if ($invoice->status !== 'unpaid') {
            return back()->with('error', 'Only unpaid invoices can get a payment reminder.');
        }

        $invoice->load(['user', 'orders']);

        if (! $invoice->user?->email) {
            return back()->with('error', 'This invoice has no customer email address.');
        }

        Notifier::invoiceReminder($invoice);
        $invoice->update(['reminded_at' => now()]);

        return back()->with('status', 'Payment reminder for '.$invoice->number.' sent to '.$invoice->user->email.'.');
    }
}
