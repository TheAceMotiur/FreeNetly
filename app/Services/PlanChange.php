<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Upgrade or downgrade one account. Money stays in WHMCS, so this service
 * only changes the plan and reports a plan that is smaller than the use.
 */
class PlanChange
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly Auditor $audit,
    ) {}

    /**
     * @return array{user: User, over: array<int, string>}
     */
    public function change(User $actor, User $target, Plan $plan): array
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

        $previous = $target->plan;

        if ($previous?->is($plan)) {
            throw ValidationException::withMessages(['plan' => 'The account already uses this plan.']);
        }

        $over = [];

        foreach (AccountLimits::KEYS as $key) {
            $limit = $plan->limitFor($key);

            if ($limit !== null && $this->limits->used($target, $key) > $limit) {
                $over[] = $key;
            }
        }

        $target->forceFill(['plan_id' => $plan->id])->save();

        $this->audit->record($actor, 'plan.change', $target, [
            'from' => $previous?->name,
            'to' => $plan->name,
            'over' => $over,
        ]);

        return [
            'user' => $target->fresh(['plan']),
            'over' => $over,
        ];
    }
}
