<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\User;
use App\Services\AccountLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PlanController extends Controller
{
    public function __construct(private readonly AccountLimits $limits) {}

    public function __invoke(Request $request): JsonResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 401);

        $plans = Plan::query()->orderBy('name')->get()->map(function (Plan $plan) use ($actor): array {
            $assignable = true;

            if (! $actor->isAdmin()) {
                foreach (AccountLimits::KEYS as $key) {
                    $limit = $plan->limitFor($key);

                    if ($limit !== null && $limit > $this->limits->limit($actor, $key)) {
                        $assignable = false;
                    }
                }
            }

            return [
                'id' => $plan->id,
                'name' => $plan->name,
                'notes' => $plan->notes,
                'limits' => [
                    'websites' => $plan->max_websites,
                    'databases' => $plan->max_databases,
                    'mailboxes' => $plan->max_mailboxes,
                    'ftp_accounts' => $plan->max_ftp_accounts,
                    'disk_mb' => $plan->max_disk_mb,
                ],
                'assignable' => $assignable,
            ];
        })->values();

        return response()->json(['data' => $plans]);
    }
}
