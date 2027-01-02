<?php

namespace App\Http\Controllers;

use App\Exceptions\IntegrationException;
use App\Models\Invoice;
use App\Models\User;
use App\Services\InvoicePayment;
use App\Services\PolarClient;
use App\Support\Activity;
use App\Support\Tax;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Shared billing API for other apps, such as OneNetly Billing.
 * All invoices, payments and renewals stay in this app.
 * The routes are protected by a shared key (see AuthenticateBillingClient).
 */
class BillingApiController extends Controller
{
    public function ping(PolarClient $polar): JsonResponse
    {
        $polarReady = $polar->configured() && trim((string) config('polar.product_id')) !== '';

        return response()->json([
            'data' => [
                'ok' => true,
                'app' => 'FreeNetly',
                'time' => now()->toIso8601String(),
                'polar' => $polarReady,
            ],
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $query = Invoice::with('user')->latest('id');
        $email = strtolower(trim((string) $request->query('email', '')));

        if ($email !== '') {
            $query->whereHas('user', fn ($builder) => $builder->where('email', $email));
        }

        $ref = trim((string) $request->query('external_ref', ''));

        if ($ref !== '') {
            $query->where('external_ref', $ref);
        }

        $status = trim((string) $request->query('status', ''));

        if ($status !== '') {
            $query->where('status', $status);
        }

        $invoices = $query->limit(100)->get()->map(fn (Invoice $invoice) => $this->invoiceData($invoice))->all();

        return response()->json(['data' => $invoices]);
    }

    /**
     * Create an unpaid invoice for another app. One external_ref makes one
     * invoice: posting the same reference again returns the first invoice.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'external_ref' => ['required', 'string', 'max:190'],
            'customer' => ['required', 'array'],
            'customer.email' => ['required', 'email', 'max:190'],
            'customer.name' => ['nullable', 'string', 'max:120'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:190'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'tax_rate' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'due_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'meta' => ['nullable', 'array'],
        ]);

        $ref = trim((string) $data['external_ref']);
        $existing = Invoice::with('user')->where('external_ref', $ref)->first();

        if ($existing) {
            return response()->json(['data' => $this->invoiceData($existing), 'created' => false]);
        }

        $items = [];

        foreach ($data['items'] as $item) {
            $items[] = [
                'description' => trim((string) $item['description']),
                'amount' => round((float) $item['amount'], 2),
            ];
        }

        $subtotal = round(array_sum(array_column($items, 'amount')), 2);

        if ($subtotal <= 0) {
            return response()->json([
                'message' => 'The invoice total must be above zero.',
                'errors' => ['items' => ['The invoice total must be above zero.']],
            ], 422);
        }

        $taxRate = round((float) ($data['tax_rate'] ?? 0), 2);
        $taxAmount = round($subtotal * $taxRate / 100, 2);
        $email = strtolower(trim((string) $data['customer']['email']));
        $name = trim((string) ($data['customer']['name'] ?? ''));
        $dueDate = ! empty($data['due_date'])
            ? Carbon::parse((string) $data['due_date'])->toDateString()
            : now()->addDays(7)->toDateString();
        $notes = trim((string) ($data['notes'] ?? ''));
        $extraMeta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        try {
            $invoice = DB::transaction(function () use ($name, $email, $items, $subtotal, $taxRate, $taxAmount, $dueDate, $notes, $extraMeta, $ref) {
                $user = User::where('email', $email)->first();

                if (! $user) {
                    $local = strstr($email, '@', true);
                    $user = User::create([
                        'name' => $name !== '' ? $name : Str::title(is_string($local) && $local !== '' ? $local : 'Customer'),
                        'email' => $email,
                        'password' => Str::random(40),
                        'email_verified_at' => now(),
                    ]);
                }

                $meta = $extraMeta;
                $meta['source'] = 'billing-api';
                $meta['subtotal'] = $subtotal;
                $meta['items'] = $items;

                $invoice = Invoice::create([
                    'user_id' => $user->id,
                    'number' => 'TMP-'.Str::uuid(),
                    'external_ref' => $ref,
                    'amount' => round($subtotal + $taxAmount, 2),
                    'discount' => 0,
                    'tax_rate' => $taxRate,
                    'tax_amount' => $taxAmount,
                    'tax_label' => Tax::label(),
                    'status' => 'unpaid',
                    'due_date' => $dueDate,
                    'notes' => $notes !== '' ? $notes : null,
                    'meta' => $meta,
                ]);

                $invoice->update([
                    'number' => 'INV-'.now()->format('Ym').'-'.str_pad((string) $invoice->id, 4, '0', STR_PAD_LEFT),
                ]);

                return $invoice;
            });
        } catch (UniqueConstraintViolationException) {
            // Another request made the same external_ref at the same moment.
            $existing = Invoice::with('user')->where('external_ref', $ref)->firstOrFail();

            return response()->json(['data' => $this->invoiceData($existing), 'created' => false]);
        }

        Activity::log('billing.invoice.created', 'Invoice '.$invoice->number.' created by the billing API ('.$ref.').', [
            'invoice_id' => $invoice->id,
            'external_ref' => $ref,
        ]);

        $invoice->load('user');

        return response()->json(['data' => $this->invoiceData($invoice), 'created' => true], 201);
    }

    public function show(string $invoice): JsonResponse
    {
        $record = $this->findInvoice($invoice);

        if (! $record) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        return response()->json(['data' => $this->invoiceData($record)]);
    }

    /**
     * Mark an invoice paid. This uses the same code as the FreeNetly checkout,
     * so renewals, activation, emails and credit work the same way. Safe to
     * call again: a paid invoice stays paid and nothing is sent twice.
     */
    public function markPaid(Request $request, string $invoice, InvoicePayment $payment): JsonResponse
    {
        $data = $request->validate([
            'method' => ['nullable', 'string', 'in:'.implode(',', array_keys(Invoice::PAYMENT_METHODS))],
            'reference' => ['nullable', 'string', 'max:190'],
        ]);

        $record = $this->findInvoice($invoice);

        if (! $record) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        if ($record->status === 'cancelled') {
            return response()->json(['message' => 'This invoice is cancelled and cannot be paid.'], 409);
        }

        if ($record->status !== 'paid' && $record->status !== 'unpaid') {
            return response()->json(['message' => 'This invoice cannot be paid.'], 409);
        }

        $result = $payment->markPaid(
            $record,
            ($data['method'] ?? null) ?: 'other',
            ($data['reference'] ?? null) ?: null,
        );

        $record = $record->fresh(['user']);

        return response()->json([
            'data' => $this->invoiceData($record),
            'already' => $result['already'],
            'result' => [
                'activated' => $result['activated'],
                'renewals' => $result['renewals'],
                'plan_changes' => $result['plan_changes'],
                'notes' => $result['notes'],
            ],
        ]);
    }

    /**
     * Start a Polar checkout for an unpaid invoice and return the link.
     * The calling app sends the customer to this link. Polar then calls the
     * FreeNetly webhook, which marks the invoice paid in this app.
     */
    public function checkout(Request $request, string $invoice, PolarClient $polar): JsonResponse
    {
        $data = $request->validate([
            'success_url' => ['nullable', 'url', 'max:500'],
            'return_url' => ['nullable', 'url', 'max:500'],
        ]);

        $record = $this->findInvoice($invoice);

        if (! $record) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        if ($record->status !== 'unpaid') {
            return response()->json(['message' => 'Only unpaid invoices can be paid.'], 409);
        }

        $fallback = route('invoices.show', $record);

        try {
            $url = $polar->createCheckoutUrl(
                $record,
                (string) (($data['success_url'] ?? null) ?: $fallback),
                (string) (($data['return_url'] ?? null) ?: $fallback),
            );
        } catch (IntegrationException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }

        $record->refresh()->load('user');

        return response()->json([
            'data' => $this->invoiceData($record),
            'checkout_url' => $url,
        ]);
    }

    public function cancel(string $invoice): JsonResponse
    {
        $record = $this->findInvoice($invoice);

        if (! $record) {
            return response()->json(['message' => 'Invoice not found.'], 404);
        }

        if ($record->status !== 'unpaid') {
            return response()->json(['message' => 'Only unpaid invoices can be cancelled.'], 409);
        }

        DB::transaction(function () use ($record) {
            $record->update([
                'status' => 'cancelled',
                'cancelled_at' => now(),
            ]);

            $record->cancelPending();
        });

        Activity::log('billing.invoice.cancelled', 'Invoice '.$record->number.' cancelled by the billing API.', [
            'invoice_id' => $record->id,
        ]);

        $record->refresh()->load('user');

        return response()->json(['data' => $this->invoiceData($record)]);
    }

    private function findInvoice(string $key): ?Invoice
    {
        return Invoice::with('user')
            ->where('external_ref', $key)
            ->orWhere('number', $key)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function invoiceData(Invoice $invoice): array
    {
        $invoice->loadMissing(['user', 'orders']);

        $meta = is_array($invoice->meta) ? $invoice->meta : [];
        $items = is_array($meta['items'] ?? null) ? $meta['items'] : [];

        if ($items === []) {
            $items = $invoice->orders->map(fn ($order) => [
                'description' => (string) $order->item_name,
                'amount' => (float) $order->amount,
            ])->all();
        }

        $subtotal = isset($meta['subtotal'])
            ? (float) $meta['subtotal']
            : round((float) $invoice->amount - (float) $invoice->tax_amount + (float) $invoice->discount + (float) $invoice->credit_used, 2);

        $polar = app(PolarClient::class);
        $payable = $invoice->status === 'unpaid'
            && $polar->configured()
            && $polar->productIdFor($invoice) !== null;

        return [
            'number' => $invoice->number,
            'external_ref' => $invoice->external_ref,
            'status' => $invoice->status,
            'payable' => $payable,
            'currency' => 'USD',
            'subtotal' => $subtotal,
            'discount' => (float) $invoice->discount,
            'tax_rate' => (float) $invoice->tax_rate,
            'tax_amount' => (float) $invoice->tax_amount,
            'amount' => (float) $invoice->amount,
            'due_date' => $invoice->due_date?->toDateString(),
            'paid_at' => $invoice->paid_at?->toDateTimeString(),
            'cancelled_at' => $invoice->cancelled_at?->toDateTimeString(),
            'payment_method' => $invoice->payment_method,
            'payment_reference' => $invoice->payment_reference,
            'customer' => [
                'name' => $invoice->user?->name,
                'email' => $invoice->user?->email,
            ],
            'items' => $items,
            'notes' => $invoice->notes,
            'url' => route('invoices.show', $invoice),
        ];
    }
}
