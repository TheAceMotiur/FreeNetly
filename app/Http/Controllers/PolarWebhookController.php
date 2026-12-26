<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\InvoicePayment;
use App\Services\PolarClient;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Receives Polar webhook events. The endpoint is public; every request is
 * checked with the webhook secret saved in Admin -> Integrations -> Polar.
 */
class PolarWebhookController extends Controller
{
    public function __invoke(Request $request, PolarClient $polar, InvoicePayment $payment): Response
    {
        if (! $polar->webhookReady()) {
            return response('Webhook secret is not set.', 503);
        }

        $payload = $request->getContent();

        $valid = $polar->verifyWebhook(
            $payload,
            $request->header('webhook-id'),
            $request->header('webhook-timestamp'),
            $request->header('webhook-signature'),
        );

        if (! $valid) {
            return response('Invalid signature.', 403);
        }

        $event = json_decode($payload, true);

        if (! is_array($event)) {
            return response('Invalid payload.', 400);
        }

        if (($event['type'] ?? '') !== 'order.paid') {
            return response('', 202);
        }

        $data = is_array($event['data'] ?? null) ? $event['data'] : [];
        $invoice = $this->findInvoice($data);

        if (! $invoice) {
            Log::warning('Polar webhook order.paid has no matching invoice.', [
                'order_id' => $data['id'] ?? null,
                'metadata' => $data['metadata'] ?? null,
            ]);

            return response('', 202);
        }

        try {
            $payment->markPaid(
                $invoice,
                'polar',
                (string) ($data['id'] ?? ''),
            );
        } catch (Throwable $exception) {
            report($exception);

            return response('Could not process the payment.', 500);
        }

        return response('', 202);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function findInvoice(array $data): ?Invoice
    {
        $meta = is_array($data['metadata'] ?? null) ? $data['metadata'] : [];
        $invoiceId = $meta['invoice_id'] ?? null;

        if (is_numeric($invoiceId)) {
            $invoice = Invoice::find((int) $invoiceId);

            if ($invoice) {
                return $invoice;
            }
        }

        $checkoutId = $data['checkout_id'] ?? null;

        if (is_string($checkoutId) && $checkoutId !== '') {
            return Invoice::where('polar_checkout_id', $checkoutId)->first();
        }

        return null;
    }
}
