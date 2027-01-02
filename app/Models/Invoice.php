<?php

namespace App\Models;

use App\Services\HostingProvisioner;
use App\Support\Activity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    public const STATUSES = ['unpaid', 'paid', 'cancelled'];

    public const PAYMENT_METHODS = [
        'bank_transfer' => 'Bank transfer',
        'card' => 'Card',
        'paypal' => 'PayPal',
        'polar' => 'Polar',
        'credit' => 'Account credit',
        'cash' => 'Cash',
        'other' => 'Other',
    ];

    protected $fillable = [
        'user_id',
        'number',
        'external_ref',
        'meta',
        'amount',
        'discount',
        'coupon_code',
        'credit_used',
        'status',
        'due_date',
        'paid_at',
        'cancelled_at',
        'reminded_at',
        'payment_method',
        'payment_reference',
        'polar_checkout_id',
        'payment_note',
        'notes',
        'tax_rate',
        'tax_amount',
        'tax_label',
        'credit_note_number',
        'credited_at',
        'dunning_stage',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'discount' => 'decimal:2',
            'credit_used' => 'decimal:2',
            'due_date' => 'date',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'reminded_at' => 'datetime',
            'tax_rate' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'credited_at' => 'datetime',
            'dunning_stage' => 'integer',
            'meta' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    public function statusLabel(): string
    {
        return ucfirst($this->status);
    }

    public function paymentMethodLabel(): ?string
    {
        if (! $this->payment_method) {
            return null;
        }

        return self::PAYMENT_METHODS[$this->payment_method] ?? ucfirst(str_replace('_', ' ', $this->payment_method));
    }

    public function isOverdue(): bool
    {
        return $this->status === 'unpaid'
            && $this->due_date !== null
            && $this->due_date->lt(today());
    }

    /**
     * Cancel every pending order on this invoice and release reserved domains.
     * Returns the number of orders that were cancelled.
     */
    public function cancelPending(): int
    {
        $count = 0;

        foreach ($this->orders()->where('status', 'pending')->get() as $order) {
            Domain::where('order_id', $order->id)->where('status', 'pending')->delete();
            $order->update(['status' => 'cancelled']);
            $count++;
        }

        return $count;
    }

    /**
     * Apply paid renewal orders: extend domain expiry dates and hosting renewal dates.
     * Returns the number of renewal orders that were applied.
     */
    public function applyRenewals(): int
    {
        $count = 0;

        foreach ($this->orders()->where('status', 'pending')->get() as $order) {
            $meta = $order->meta ?? [];

            if (empty($meta['renewal'])) {
                continue;
            }

            $targetId = $meta['target_id'] ?? null;
            $years = max(1, (int) ($meta['years'] ?? 1));

            if (($meta['target_type'] ?? null) === 'domain') {
                $domain = Domain::find($targetId);

                if ($domain && $domain->user_id === $order->user_id) {
                    // NameSilo renewals run at the registrar in InvoicePayment so a
                    // failed renewal stays pending and can be retried.
                    $registrar = app(\App\Services\NameSiloClient::class);

                    if ($domain->registrar === 'namesilo' && $registrar->configured()) {
                        continue;
                    }

                    $base = $domain->expires_at && $domain->expires_at->isFuture()
                        ? $domain->expires_at->copy()
                        : now();

                    $domain->update(['expires_at' => $base->addYears($years)]);
                }
            } elseif (($meta['target_type'] ?? null) === 'hosting') {
                $original = Order::find($targetId);

                if ($original && $original->user_id === $order->user_id) {
                    $base = $original->renews_at && $original->renews_at->isFuture()
                        ? $original->renews_at->copy()
                        : now();

                    // A new paid month resets the auto-renew notice for the next charge.
                    $original->update(['renews_at' => $base->addMonth(), 'auto_renew_noticed_at' => null]);

                    if ($order->hosting_plan_id === null) {
                        $order->hosting_plan_id = $original->hosting_plan_id;
                    }

                    // A downgrade waits for this renewal. Switch the plan now.
                    $originalMeta = $original->meta ?? [];
                    $pendingPlanId = $originalMeta['pending_plan_id'] ?? null;
                    $pendingPlan = is_numeric($pendingPlanId) ? HostingPlan::find((int) $pendingPlanId) : null;

                    if ($pendingPlan) {
                        unset($originalMeta['pending_plan_id'], $originalMeta['pending_plan_name'], $originalMeta['pending_plan_at']);
                        $original->update([
                            'hosting_plan_id' => $pendingPlan->id,
                            'item_name' => $pendingPlan->name.' hosting',
                            'amount' => (float) $pendingPlan->price,
                            'meta' => $originalMeta,
                        ]);

                        $this->syncPanelPackage($original);
                    }
                }
            }

            $order->status = 'active';
            $order->save();
            $count++;
        }

        return $count;
    }

    /**
     * Apply paid plan-change orders: switch the original hosting order to the
     * new plan. Returns the number of plan changes applied.
     */
    /**
     * Change the panel package of the order to the package of its new plan.
     * A panel problem never stops the plan change; it goes to the activity log.
     */
    private function syncPanelPackage(Order $order): void
    {
        if ($order->type !== 'hosting' || $order->status !== 'active') {
            return;
        }

        try {
            $result = app(HostingProvisioner::class)->changePackage($order);
        } catch (\Throwable $exception) {
            $result = ['status' => 'failed', 'message' => $exception->getMessage()];
        }

        $status = (string) ($result['status'] ?? '');
        $message = (string) ($result['message'] ?? 'The panel package was not changed.');

        if ($status === 'changed') {
            Activity::log('order.plan_package', 'Order #'.$order->id.': '.$message, ['order_id' => $order->id]);
        } elseif (! in_array($status, ['unchanged', 'not_configured'], true)) {
            Activity::log('order.plan_package_failed', 'Order #'.$order->id.': '.$message, ['order_id' => $order->id]);
        }
    }

    public function applyPlanChanges(): int
    {
        $count = 0;

        foreach ($this->orders()->where('status', 'pending')->get() as $order) {
            $meta = $order->meta ?? [];

            if (empty($meta['plan_change'])) {
                continue;
            }

            $original = Order::find($meta['target_id'] ?? null);
            $plan = HostingPlan::find($meta['plan_id'] ?? null);

            if ($original && $original->user_id === $order->user_id && $original->type === 'hosting' && $plan) {
                $originalMeta = $original->meta ?? [];
                unset($originalMeta['pending_plan_id'], $originalMeta['pending_plan_name'], $originalMeta['pending_plan_at']);

                $original->update([
                    'hosting_plan_id' => $plan->id,
                    'item_name' => $plan->name.' hosting',
                    'amount' => (float) $plan->price,
                    'meta' => $originalMeta,
                ]);

                $this->syncPanelPackage($original);

                $count++;
            }

            $order->update(['status' => 'active']);
        }

        return $count;
    }
}
