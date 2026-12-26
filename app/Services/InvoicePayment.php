<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Models\Invoice;
use App\Models\Order;
use App\Support\Activity;
use App\Support\Notifier;
use Illuminate\Support\Facades\DB;

/**
 * Mark an invoice paid and activate its pending orders: renewals are applied,
 * hosting accounts are created on the panel, and domains are registered.
 */
class InvoicePayment
{
    public function __construct(
        private HostingProvisioner $hosting,
        private ResellerClubClient $resellerclub,
    ) {}

    /**
     * @return array{renewals: int, activated: int, notes: list<string>, already: bool}
     */
    public function markPaid(Invoice $invoice, ?string $method = null, ?string $reference = null): array
    {
        $notes = [];
        $renewals = 0;
        $activated = 0;
        $already = false;

        DB::transaction(function () use ($invoice, $method, $reference, &$notes, &$renewals, &$activated, &$already) {
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status === 'paid') {
                $already = true;

                return;
            }

            $update = [
                'status' => 'paid',
                'paid_at' => now(),
                'cancelled_at' => null,
            ];

            if ($method !== null && $method !== '') {
                $update['payment_method'] = $method;
            }

            if ($reference !== null && $reference !== '') {
                $update['payment_reference'] = $reference;
            }

            $fresh->update($update);
            $renewals = $fresh->applyRenewals();

            $pending = $fresh->orders()->where('status', 'pending')->with('user')->get();

            foreach ($pending as $order) {
                $meta = $order->meta ?? [];

                try {
                    if ($order->type === 'hosting') {
                        $info = $this->hosting->ensureActive($order);
                        $meta['freenetly'] = $info;

                        if (! in_array($info['status'] ?? '', ['created', 'resumed', 'already_active'], true)) {
                            $order->update(['meta' => $meta]);

                            if (! empty($info['message'])) {
                                $notes[] = 'Order #'.$order->id.': '.$info['message'];
                            }

                            continue;
                        }

                        $order->update([
                            'status' => 'active',
                            'renews_at' => $order->renews_at ?? now()->addMonth(),
                            'meta' => $meta,
                        ]);

                        $activated++;

                        if (! empty($info['message'])) {
                            $notes[] = 'Order #'.$order->id.': '.$info['message'];
                        }
                    } elseif ($order->type === 'domain') {
                        $notes[] = 'Order #'.$order->id.': '.$this->activateDomain($order, $meta);
                        $activated++;
                    }
                } catch (IntegrationException $exception) {
                    $meta['last_error'] = [
                        'message' => $exception->getMessage(),
                        'at' => now()->toIso8601String(),
                    ];

                    $order->update(['meta' => $meta]);
                    $notes[] = 'Order #'.$order->id.' is still pending: '.$exception->getMessage();
                }
            }
        });

        $invoice->refresh();

        if (! $already) {
            Activity::log('invoice.paid', 'Invoice '.$invoice->number.' is paid'.($method ? ' via '.$method : '').'.', [
                'invoice_id' => $invoice->id,
                'renewals' => $renewals,
                'activated' => $activated,
            ]);

            $invoice->load(['user', 'orders']);
            Notifier::invoicePaid($invoice);
        }

        return [
            'renewals' => $renewals,
            'activated' => $activated,
            'notes' => $notes,
            'already' => $already,
        ];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function activateDomain(Order $order, array &$meta): string
    {
        $domain = Domain::where('order_id', $order->id)->first();
        $note = null;

        if ($this->resellerclub->configured()
            && ! (($meta['registrar'] ?? null) === 'resellerclub' && isset($meta['registrar_result']['order_id']))) {
            if (! $domain) {
                throw new IntegrationException('The reserved domain record is missing. Release the order and buy the domain again.');
            }

            $contact = $meta['contact'] ?? null;

            if (! is_array($contact)) {
                throw new IntegrationException('The order has no registrant contact details.');
            }

            $years = max(1, (int) ($meta['years'] ?? config('domains.registration_years', 1)));

            $result = $this->resellerclub->register($order->user, $contact, $domain->name, $years, $order);

            $meta['registrar'] = 'resellerclub';
            $meta['registrar_result'] = $result;
            $note = 'The domain '.$domain->name.' is registered at ResellerClub.';
        }

        if ($domain) {
            $years = (int) ($meta['years'] ?? config('domains.registration_years', 1));
            $update = [
                'status' => 'active',
                'registered_at' => $domain->registered_at ?? now(),
                'expires_at' => now()->addYears($years),
            ];

            if (($meta['registrar'] ?? null) === 'resellerclub' && isset($meta['registrar_result']['order_id'])) {
                $update['registrar'] = 'resellerclub';
                $update['registrar_order_id'] = $meta['registrar_result']['order_id'];
            }

            $domain->update($update);
        }

        $order->update(['status' => 'active', 'meta' => $meta]);

        return $note ?? 'The domain order for '.($order->domain ?? 'your domain').' is active.';
    }
}
