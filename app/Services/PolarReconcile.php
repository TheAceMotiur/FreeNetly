<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Invoice;
use App\Support\Notifier;
use Throwable;

/**
 * Checks Polar for payments that never reached us by webhook, and finds paid
 * invoices whose orders still wait for activation.
 */
class PolarReconcile
{
    public function __construct(
        private PolarClient $polar,
        private InvoicePayment $payments,
    ) {}

    /**
     * Check recent unpaid invoices that have a Polar checkout.
     *
     * @return array{checked: int, paid: int, errors: int}
     */
    public function unpaidInvoices(): array
    {
        if (! $this->polar->configured()) {
            return ['checked' => 0, 'paid' => 0, 'errors' => 0];
        }

        $invoices = Invoice::where('status', 'unpaid')
            ->whereNotNull('polar_checkout_id')
            ->where('updated_at', '>=', now()->subDays(14))
            ->get();

        $checked = 0;
        $paid = 0;
        $errors = 0;

        foreach ($invoices as $invoice) {
            $checked++;

            try {
                if ($this->reconcileInvoice($invoice)) {
                    $paid++;
                }
            } catch (Throwable $exception) {
                $errors++;
                report($exception);
            }
        }

        return compact('checked', 'paid', 'errors');
    }

    /**
     * Check one unpaid invoice at Polar and mark it paid when the payment went through.
     * Returns true when the invoice was marked paid now.
     */
    public function reconcileInvoice(Invoice $invoice): bool
    {
        if ($invoice->status !== 'unpaid') {
            return false;
        }

        $checkoutId = trim((string) $invoice->polar_checkout_id);

        if ($checkoutId === '') {
            throw new IntegrationException('This invoice has no Polar checkout to check.');
        }

        $checkout = $this->polar->getCheckout($checkoutId);

        // Polar docs: only "succeeded" means the payment went through.
        if (($checkout['status'] ?? '') !== 'succeeded') {
            return false;
        }

        $reference = $checkoutId;
        $orders = $this->polar->listOrders(['checkout_id' => $checkoutId]);

        foreach ($orders as $order) {
            if (is_array($order) && ($order['status'] ?? '') === 'paid') {
                $reference = (string) ($order['id'] ?? $checkoutId);

                break;
            }
        }

        $this->payments->markPaid($invoice, 'polar', $reference);

        return true;
    }

    /**
     * Count paid invoices with pending orders and alert the admin about them.
     *
     * @return array{invoices: int}
     */
    public function paidWithPending(bool $alert = false): array
    {
        $invoices = Invoice::where('status', 'paid')
            ->whereHas('orders', fn ($query) => $query->where('status', 'pending'))
            ->get();

        if ($alert && $invoices->isNotEmpty()) {
            $list = $invoices->take(10)
                ->map(fn (Invoice $invoice) => $invoice->number.' ($'.number_format((float) $invoice->amount, 2).')')
                ->implode(', ');

            Notifier::adminAlert(
                'paid-unprovisioned',
                'These paid invoices still have pending orders: '.$list.'. Retry the activation in Admin → Invoices or run php artisan payments:retry-pending.',
            );
        }

        return ['invoices' => $invoices->count()];
    }

    /**
     * Retry activation for every paid invoice that still has pending orders.
     *
     * @return array{retried: int, activated: int, notes: list<string>}
     */
    public function retryAllPending(): array
    {
        $retried = 0;
        $activated = 0;
        $notes = [];

        foreach (Invoice::where('status', 'paid')->whereHas('orders', fn ($query) => $query->where('status', 'pending'))->get() as $invoice) {
            $retried++;
            $result = $this->payments->retryPending($invoice);
            $activated += $result['activated'];

            foreach ($result['notes'] as $note) {
                $notes[] = $invoice->number.': '.$note;
            }
        }

        return compact('retried', 'activated', 'notes');
    }
}
