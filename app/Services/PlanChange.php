<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Upgrade or downgrade one account. The price difference is prorated for the
 * days left in the period; a plan that is smaller than the use is allowed but
 * reported, so the account can clean up first.
 */
class PlanChange
{
    public function __construct(
        private readonly Billing $billing,
        private readonly AccountLimits $limits,
        private readonly Auditor $audit,
    ) {}

    /**
     * @return array{user: User, invoice: Invoice|null, amount_cents: int, over: array<int, string>}
     */
    public function change(User $actor, User $target, Plan $plan, int $daysLeft = 30): array
    {
        if (! $actor->isAdmin() && ! $actor->is($target) && ! ($actor->isReseller() && (int) $target->parent_id === $actor->id)) {
            throw ValidationException::withMessages(['plan' => 'This account is not yours to change.']);
        }

        if ($actor->isReseller()) {
            foreach (AccountLimits::KEYS as $key) {
                $planLimit = $plan->limitFor($key);
                $own = $this->limits->limit($actor, $key);

                if ($planLimit !== null && $planLimit > $own) {
                    throw ValidationException::withMessages([
                        'plan' => 'The plan '.$plan->name.' gives more '.$key.' than you have.',
                    ]);
                }
            }
        }

        $over = [];
        $previous = $target->plan;

        if ($previous?->is($plan)) {
            throw ValidationException::withMessages(['plan' => 'The account already uses this plan.']);
        }

        foreach (AccountLimits::KEYS as $key) {
            $limit = $plan->limitFor($key);

            if ($limit !== null && $this->limits->used($target, $key) > $limit) {
                $over[] = $key;
            }
        }

        $amount = $this->billing->prorate($previous, $plan, $daysLeft);

        $invoice = DB::transaction(function () use ($target, $plan, $amount, $previous): ?Invoice {
            $target->forceFill(['plan_id' => $plan->id])->save();

            return $amount > 0
                ? $this->billing->invoice($target, [[
                    'label' => 'Change from '.($previous?->name ?? 'no plan').' to '.$plan->name,
                    'amount_cents' => $amount,
                ]])
                : null;
        });

        $this->audit->record($actor, 'billing.plan_change', $target, [
            'from' => $previous?->name,
            'to' => $plan->name,
            'amount_cents' => $amount,
            'over' => $over,
        ]);

        return [
            'user' => $target->fresh(['plan']),
            'invoice' => $invoice,
            'amount_cents' => $amount,
            'over' => $over,
        ];
    }
}
