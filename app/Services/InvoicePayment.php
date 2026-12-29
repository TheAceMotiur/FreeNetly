<?php

namespace App\Services;

use App\Exceptions\IntegrationException;
use App\Models\Domain;
use App\Models\DomainTransfer;
use App\Models\HostingPlan;
use App\Models\Invoice;
use App\Models\Order;
use App\Support\Activity;
use App\Support\Dunning;
use App\Support\Notifier;
use App\Support\ReferralRewards;
use Illuminate\Support\Facades\DB;

/**
 * Mark an invoice paid and activate its pending orders: renewals are applied,
 * plan changes are applied, hosting accounts are created on the panel, and
 * domains are registered.
 */
class InvoicePayment
{
    public function __construct(
        private HostingProvisioner $hosting,
        private NameSiloClient $namesilo,
    ) {}

    /**
     * @return array{renewals: int, plan_changes: int, activated: int, notes: list<string>, already: bool}
     */
    public function markPaid(Invoice $invoice, ?string $method = null, ?string $reference = null): array
    {
        $notes = [];
        $renewals = 0;
        $planChanges = 0;
        $activated = 0;
        $already = false;
        $originalStatus = (string) $invoice->status;

        DB::transaction(function () use ($invoice, $method, $reference, &$notes, &$renewals, &$planChanges, &$activated, &$already) {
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
            $planChanges = $fresh->applyPlanChanges();

            // A paid renewal turns a service back on when it was suspended for non-payment.
            Dunning::resumeHostingFor($fresh);

            $activated = $this->activatePending($fresh, $notes);
        });

        $invoice->refresh();

        if (! $already) {
            Activity::log('invoice.paid', 'Invoice '.$invoice->number.' is paid'.($method ? ' via '.$method : '').'.', [
                'invoice_id' => $invoice->id,
                'renewals' => $renewals,
                'plan_changes' => $planChanges,
                'activated' => $activated,
            ], [
                'status' => ['old' => $originalStatus, 'new' => 'paid'],
            ]);

            $invoice->load(['user', 'orders']);
            Notifier::invoicePaid($invoice);
            ReferralRewards::handle($invoice);
        }

        return [
            'renewals' => $renewals,
            'plan_changes' => $planChanges,
            'activated' => $activated,
            'notes' => $notes,
            'already' => $already,
        ];
    }

    /**
     * Try to activate the pending orders on an invoice that is already paid.
     * Used after a panel or registrar outage.
     *
     * @return array{activated: int, notes: list<string>}
     */
    public function retryPending(Invoice $invoice): array
    {
        $notes = [];
        $activated = 0;

        DB::transaction(function () use ($invoice, &$notes, &$activated) {
            $fresh = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== 'paid') {
                return;
            }

            $activated = $this->activatePending($fresh, $notes);
        });

        if ($activated > 0) {
            Activity::log('invoice.retried', 'Pending orders on invoice '.$invoice->number.' were activated.', [
                'invoice_id' => $invoice->id,
                'activated' => $activated,
            ]);
        }

        return ['activated' => $activated, 'notes' => $notes];
    }

    /**
     * Create hosting accounts and register domains for pending non-renewal orders.
     *
     * @param  list<string>  $notes
     */
    private function activatePending(Invoice $invoice, array &$notes): int
    {
        $activated = 0;
        $pending = $invoice->orders()->where('status', 'pending')->with('user')->get();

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

                    $plan = $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
                    $isFree = $plan !== null && (float) $plan->price <= 0;

                    $order->update([
                        'status' => 'active',
                        // Free plans never renew, so they need no renewal date.
                        'renews_at' => $isFree ? null : ($order->renews_at ?? now()->addMonth()),
                        'meta' => $meta,
                    ]);

                    $activated++;

                    if (! empty($info['message'])) {
                        $notes[] = 'Order #'.$order->id.': '.$info['message'];
                    }
                } elseif ($order->type === 'domain' && ! empty($meta['renewal'])) {
                    $notes[] = 'Order #'.$order->id.': '.$this->renewDomain($order, $meta);
                    $activated++;
                } elseif ($order->type === 'domain') {
                    $notes[] = 'Order #'.$order->id.': '.$this->activateDomain($order, $meta);
                    $activated++;
                } elseif ($order->type === 'addon') {
                    // One-time extras need no outside call. Payment makes them active.
                    $order->update(['status' => 'active']);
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

        return $activated;
    }

    /**
     * Renew a domain from a paid renewal order. NameSilo domains renew at the
     * registrar; manual domains only get the saved expiry date extended.
     *
     * @param  array<string, mixed>  $meta
     */
    private function renewDomain(Order $order, array &$meta): string
    {
        $domain = Domain::find($meta['target_id'] ?? null);

        if (! $domain || $domain->user_id !== $order->user_id) {
            throw new IntegrationException('The domain record for this renewal is missing.');
        }

        $years = max(1, (int) ($meta['years'] ?? 1));
        $base = $domain->expires_at && $domain->expires_at->isFuture()
            ? $domain->expires_at->copy()
            : now();

        if ($this->namesilo->configured() && $domain->registrar === 'namesilo') {
            $this->namesilo->renew($domain->name, $years);
            $domain->update([
                'expires_at' => $base->addYears($years),
                'registrar_synced_at' => now(),
            ]);

            $order->update(['status' => 'active']);

            return 'The domain '.$domain->name.' is renewed at NameSilo for '.$years.' year(s).';
        }

        $domain->update(['expires_at' => $base->addYears($years)]);
        $order->update(['status' => 'active']);

        return 'The domain '.$domain->name.' is renewed for '.$years.' year(s).';
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function activateDomain(Order $order, array &$meta): string
    {
        $domain = Domain::where('order_id', $order->id)->first();
        $note = null;
        $isTransfer = ! empty($meta['transfer']);
        $years = max(1, (int) ($meta['years'] ?? config('domains.registration_years', 1)));

        if ($this->namesilo->configured()
            && ! (($meta['registrar'] ?? null) === 'namesilo' && isset($meta['registrar_result']['order_id']))) {
            if (! $domain) {
                throw new IntegrationException($isTransfer
                    ? 'The domain record for this transfer is missing. Ask the customer to start the transfer again.'
                    : 'The reserved domain record is missing. Release the order and buy the domain again.');
            }

            $contact = $meta['contact'] ?? null;

            if (! is_array($contact)) {
                throw new IntegrationException('The order has no registrant contact details.');
            }

            if ($isTransfer) {
                $result = $this->namesilo->transfer($contact, $domain->name, $years, $meta['auth_code'] ?? null, $order);
                $meta['registrar'] = 'namesilo';
                $meta['registrar_result'] = $result;
                $note = 'The transfer of '.$domain->name.' is sent to NameSilo. It can take up to 5 days.';
            } else {
                $result = $this->namesilo->register($contact, $domain->name, $years, $order);
                $meta['registrar'] = 'namesilo';
                $meta['registrar_result'] = $result;
                $note = 'The domain '.$domain->name.' is registered at NameSilo.';
            }
        }

        if ($domain) {
            if ($isTransfer) {
                $update = [
                    'status' => 'transferring',
                    'transfer_status' => 'in_progress',
                    'transfer_requested_at' => $domain->transfer_requested_at ?? now(),
                    'expires_at' => $domain->expires_at ?? now()->addYears($years),
                ];

                if (($meta['registrar'] ?? null) === 'namesilo' && isset($meta['registrar_result']['order_id'])) {
                    $update['registrar'] = 'namesilo';
                    $update['registrar_order_id'] = $meta['registrar_result']['order_id'];
                }

                $domain->update($update);

                $transfer = DomainTransfer::where('order_id', $order->id)->first();

                if ($transfer) {
                    $transfer->update(array_filter([
                        'status' => ($meta['registrar'] ?? null) === 'namesilo' ? 'submitted' : 'in_progress',
                        'registrar' => $meta['registrar'] ?? 'manual',
                        'registrar_order_id' => $meta['registrar_result']['order_id'] ?? null,
                        'message' => $note,
                    ], fn ($value) => $value !== null));
                }
            } else {
                $update = [
                    'status' => 'active',
                    'registered_at' => $domain->registered_at ?? now(),
                    'expires_at' => now()->addYears($years),
                ];

                if (($meta['registrar'] ?? null) === 'namesilo' && isset($meta['registrar_result']['order_id'])) {
                    $update['registrar'] = 'namesilo';
                    $update['registrar_order_id'] = $meta['registrar_result']['order_id'];
                }

                $domain->update($update);
            }
        }

        $order->update(['status' => 'active', 'meta' => $meta]);

        if ($note !== null) {
            return $note;
        }

        return $isTransfer
            ? 'The transfer of '.($order->domain ?? 'your domain').' is in progress. We update you when it completes.'
            : 'The domain order for '.($order->domain ?? 'your domain').' is active.';
    }
}
