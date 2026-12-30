<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Services\InvoicePayment;
use App\Services\PolarClient;
use App\Services\PolarReconcile;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class InvoiceController extends Controller
{
    public function index(Request $request): View
    {
        [$query, $status, $overdue, $q] = $this->buildQuery($request);

        $invoices = $query->with(['user', 'orders'])
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.invoices.index', [
            'invoices' => $invoices,
            'status' => $status,
            'overdue' => $overdue,
            'q' => $q,
            'counts' => Invoice::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'overdueCount' => $this->overdueCount(),
            'totals' => [
                'paid' => (float) Invoice::where('status', 'paid')->sum('amount'),
                'unpaid' => (float) Invoice::where('status', 'unpaid')->sum('amount'),
            ],
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$query] = $this->buildQuery($request);

        $invoices = $this->applySelection($query, $request)->with(['user', 'orders'])->latest()->get();

        return response()->streamDownload(function () use ($invoices) {
            $out = fopen('php://output', 'w');

            fputcsv($out, [
                'Invoice', 'Status', 'Customer', 'Email', 'Items', 'Amount', 'Discount',
                'Promo code', 'Due date', 'Paid on', 'Payment method', 'Payment reference', 'Created',
            ]);

            foreach ($invoices as $invoice) {
                fputcsv($out, [
                    $invoice->number,
                    $invoice->isOverdue() ? 'overdue' : $invoice->status,
                    $invoice->user->name ?? 'Deleted user',
                    $invoice->user->email ?? '',
                    $invoice->orders->pluck('item_name')->implode('; '),
                    number_format((float) $invoice->amount, 2, '.', ''),
                    number_format((float) $invoice->discount, 2, '.', ''),
                    $invoice->coupon_code ?? '',
                    $invoice->due_date?->format('Y-m-d') ?? '',
                    $invoice->paid_at?->format('Y-m-d H:i') ?? '',
                    $invoice->payment_method ?? '',
                    $invoice->payment_reference ?? '',
                    $invoice->created_at->format('Y-m-d H:i'),
                ]);
            }

            fclose($out);
        }, 'invoices-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function updateStatus(Request $request, Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Invoice::STATUSES)],
        ]);

        [$ok, $message] = $this->applyStatus($invoice, $data['status'], $payment);

        return back()->with($ok ? 'status' : 'error', $message);
    }

    /**
     * Change the status of several invoices from the list page.
     */
    public function bulk(Request $request, InvoicePayment $payment): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(Invoice::STATUSES)],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ], [
            'ids.required' => 'Tick at least one invoice.',
            'ids.min' => 'Tick at least one invoice.',
        ]);

        $invoices = Invoice::whereIn('id', $data['ids'])->get();
        $done = 0;
        $errors = [];

        foreach ($invoices as $invoice) {
            [$ok, $message] = $this->applyStatus($invoice, $data['status'], $payment);

            if ($ok) {
                $done++;
            } else {
                $errors[] = $message;
            }
        }

        Activity::log('invoice.bulk', 'Bulk status '.$data['status'].' on '.$done.' invoice(s).', [
            'to' => $data['status'],
            'done' => $done,
            'ids' => $invoices->pluck('id')->all(),
        ]);

        $response = back()->with('status', $done.' invoice(s) are now '.$data['status'].'.');

        if ($errors !== []) {
            $response = $response->with('error', implode(' | ', $errors));
        }

        return $response;
    }

    /**
     * @return array{0: bool, 1: string}
     */
    private function applyStatus(Invoice $invoice, string $new, InvoicePayment $payment): array
    {
        $originalStatus = $invoice->status;

        if ($new === $invoice->status) {
            return [true, 'Invoice '.$invoice->number.' is already '.$new.'.'];
        }

        if ($new === 'paid') {
            // Mark paid, apply renewals, and activate hosting and domain orders.
            $result = $payment->markPaid($invoice);

            $message = 'Invoice '.$invoice->number.' is marked paid. The customer was notified.';

            if ($result['renewals'] > 0) {
                $message .= ' '.$result['renewals'].' renewal(s) applied.';
            }

            if (($result['plan_changes'] ?? 0) > 0) {
                $message .= ' '.$result['plan_changes'].' plan change(s) applied.';
            }

            if ($result['activated'] > 0) {
                $message .= ' '.$result['activated'].' order(s) activated.';
            }

            if ($result['notes'] !== []) {
                $message .= ' '.implode(' ', $result['notes']);
            }

            return [true, $message];
        }

        $creditNote = null;
        $wasPaid = $invoice->status === 'paid';

        DB::transaction(function () use ($invoice, $new, $wasPaid, &$creditNote) {
            $update = [
                'status' => $new,
                'paid_at' => null,
                'cancelled_at' => $new === 'cancelled' ? now() : null,
            ];

            // Cancelling a paid invoice needs a credit note for the books.
            if ($new === 'cancelled' && $wasPaid && blank($invoice->credit_note_number)) {
                $creditNote = 'CN-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT);
                $update['credit_note_number'] = $creditNote;
                $update['credited_at'] = now();
            }

            $invoice->update($update);

            if ($new === 'cancelled') {
                $invoice->cancelPending();
            }
        });

        Activity::log('invoice.status', 'Invoice '.$invoice->number.' changed from '.$originalStatus.' to '.$new, [
            'invoice_id' => $invoice->id,
            'to' => $new,
            'credit_note' => $creditNote,
        ], [
            'status' => ['old' => $originalStatus, 'new' => $new],
        ]);

        if ($new === 'cancelled') {
            return [true, 'Invoice '.$invoice->number.' is cancelled. Pending orders on it are cancelled too.'.($creditNote ? ' Credit note '.$creditNote.' is added for the paid amount.' : '')];
        }

        return [true, 'Invoice '.$invoice->number.' is marked unpaid.'];
    }

    /**
     * Restrict a query to the ticked IDs from the list page.
     *
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    private function applySelection(Builder $query, Request $request): Builder
    {
        $ids = array_values(array_filter(
            (array) $request->query('ids', []),
            fn ($id) => is_scalar($id) && ctype_digit((string) $id),
        ));

        if ($ids !== []) {
            $query->whereIn('id', array_map('intval', $ids));
        }

        return $query;
    }

    /**
     * One-click action: mark an invoice paid and run the same steps as the status form.
     */
    public function markPaid(Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        if ($invoice->status === 'paid') {
            return back()->with('status', 'Invoice '.$invoice->number.' is already paid.');
        }

        $result = $payment->markPaid($invoice);

        $message = 'Invoice '.$invoice->number.' is marked paid. The customer was notified.';

        if ($result['renewals'] > 0) {
            $message .= ' '.$result['renewals'].' renewal(s) applied.';
        }

        if (($result['plan_changes'] ?? 0) > 0) {
            $message .= ' '.$result['plan_changes'].' plan change(s) applied.';
        }

        if ($result['activated'] > 0) {
            $message .= ' '.$result['activated'].' order(s) activated.';
        }

        if ($result['notes'] !== []) {
            $message .= ' '.implode(' ', $result['notes']);
        }

        return back()->with('status', $message);
    }

    /**
     * Check one unpaid invoice at Polar when the webhook may have been missed.
     */
    public function checkPayment(Invoice $invoice, PolarReconcile $reconcile): RedirectResponse
    {
        try {
            $paid = $reconcile->reconcileInvoice($invoice);
        } catch (Throwable $exception) {
            return back()->with('error', $exception->getMessage());
        }

        if ($paid) {
            return back()->with('status', 'Polar shows invoice '.$invoice->number.' is paid. The invoice is marked paid now.');
        }

        return back()->with('status', 'Polar shows invoice '.$invoice->number.' is not paid yet. The customer can still pay it.');
    }

    /**
     * Check all recent unpaid Polar invoices at once.
     */
    public function reconcile(PolarReconcile $reconcile, PolarClient $polar): RedirectResponse
    {
        if (! $polar->configured()) {
            return back()->with('error', 'Connect Polar first in Admin → Integrations.');
        }

        $result = $reconcile->unpaidInvoices();
        $stuck = $reconcile->paidWithPending(true)['invoices'];

        $message = 'Polar check done: '.$result['checked'].' unpaid invoice(s) checked, '.$result['paid'].' marked paid.';

        if ($result['errors'] > 0) {
            $message .= ' '.$result['errors'].' check(s) failed; see the log.';
        }

        if ($stuck > 0) {
            $message .= ' '.$stuck.' paid invoice(s) still have pending orders. Use Retry pending orders.';
        }

        Activity::log('invoices.reconciled', $message, $result);

        return back()->with('status', $message);
    }

    /**
     * Retry activation for every paid invoice that still has pending orders.
     */
    public function retryPendingAll(PolarReconcile $reconcile): RedirectResponse
    {
        $result = $reconcile->retryAllPending();

        if ($result['retried'] === 0) {
            return back()->with('status', 'No paid invoice has pending orders.');
        }

        $message = 'Retried '.$result['retried'].' invoice(s): '.$result['activated'].' order(s) activated.';

        if ($result['notes'] !== []) {
            $message .= ' '.implode(' ', array_slice($result['notes'], 0, 3));
        }

        return back()->with('status', $message);
    }

    /**
     * Retry activation of the pending orders on one paid invoice.
     */
    public function retryPending(Invoice $invoice, InvoicePayment $payment): RedirectResponse
    {
        if ($invoice->status !== 'paid') {
            return back()->with('error', 'Only paid invoices can activate pending orders.');
        }

        $result = $payment->retryPending($invoice);
        $message = $result['activated'] > 0
            ? 'Invoice '.$invoice->number.': '.$result['activated'].' order(s) activated.'
            : 'Invoice '.$invoice->number.': no pending order could be activated.';

        if ($result['notes'] !== []) {
            $message .= ' '.implode(' ', $result['notes']);
        }

        return back()->with('status', $message);
    }

    /**
     * One-click action: email the invoice to the customer again.
     */
    public function resendEmail(Invoice $invoice): RedirectResponse
    {
        $invoice->load(['user', 'orders']);

        if (! $invoice->user?->email) {
            return back()->with('error', 'This invoice has no customer email address.');
        }

        if ($invoice->status === 'cancelled') {
            return back()->with('error', 'Cancelled invoices cannot be emailed to the customer.');
        }

        if ($invoice->status === 'paid') {
            Notifier::invoicePaid($invoice);
            $label = 'Paid invoice email';
        } else {
            Notifier::invoiceReminder($invoice);
            $invoice->update(['reminded_at' => now()]);
            $label = 'Invoice email';
        }

        Activity::log('invoice.emailed', $label.' sent for invoice '.$invoice->number, ['invoice_id' => $invoice->id]);

        return back()->with('status', $label.' for '.$invoice->number.' sent to '.$invoice->user->email.'.');
    }

    public function updatePayment(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'payment_method' => ['nullable', 'string', Rule::in(array_keys(Invoice::PAYMENT_METHODS))],
            'payment_reference' => ['nullable', 'string', 'max:190'],
            'payment_note' => ['nullable', 'string', 'max:1000'],
        ]);

        $invoice->update([
            'payment_method' => $data['payment_method'] ?? null,
            'payment_reference' => trim((string) ($data['payment_reference'] ?? '')) ?: null,
            'payment_note' => trim((string) ($data['payment_note'] ?? '')) ?: null,
        ]);

        Activity::log('invoice.payment', 'Payment details saved for invoice '.$invoice->number, [
            'invoice_id' => $invoice->id,
            'method' => $invoice->payment_method,
        ]);

        return back()->with('status', 'Payment details saved for invoice '.$invoice->number.'.');
    }

    public function updateNotes(Request $request, Invoice $invoice): RedirectResponse
    {
        $data = $request->validate([
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $invoice->update([
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
        ]);

        Activity::log('invoice.notes', 'Invoice note saved for '.$invoice->number, ['invoice_id' => $invoice->id]);

        return back()->with('status', 'Invoice note saved for '.$invoice->number.'.');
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
        Activity::log('invoice.reminded', 'Payment reminder sent for invoice '.$invoice->number, ['invoice_id' => $invoice->id]);

        return back()->with('status', 'Payment reminder for '.$invoice->number.' sent to '.$invoice->user->email.'.');
    }

    /**
     * Build the filtered invoice query from the request.
     *
     * @return array{0: Builder<Invoice>, 1: ?string, 2: bool, 3: string}
     */
    private function buildQuery(Request $request): array
    {
        $raw = (string) $request->query('status', '');
        $overdue = $raw === 'overdue';
        $status = in_array($raw, Invoice::STATUSES, true) ? $raw : null;
        $q = trim((string) $request->query('q', ''));
        $like = '%'.addcslashes($q, '%_\\').'%';

        $query = Invoice::query()
            ->when($status, fn ($query) => $query->where('status', $status))
            ->when($overdue, fn ($query) => $query->where('status', 'unpaid')->whereNotNull('due_date')->whereDate('due_date', '<', today()))
            ->when($q !== '', function ($query) use ($q, $like) {
                $query->where(function ($inner) use ($q, $like) {
                    $inner->where('number', 'like', $like)
                        ->orWhere('coupon_code', 'like', $like)
                        ->orWhere('payment_reference', 'like', $like)
                        ->orWhereHas('user', fn ($user) => $user->where('name', 'like', $like)->orWhere('email', 'like', $like))
                        ->orWhereHas('orders', fn ($order) => $order->where('item_name', 'like', $like)->orWhere('domain', 'like', $like));

                    if (ctype_digit($q)) {
                        $inner->orWhere('id', (int) $q);
                    }
                });
            });

        return [$query, $status, $overdue, $q];
    }

    private function overdueCount(): int
    {
        return Invoice::where('status', 'unpaid')
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', today())
            ->count();
    }
}
