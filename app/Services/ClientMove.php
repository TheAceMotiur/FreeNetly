<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\AccountTransfer;
use App\Models\DatabaseInstance;
use App\Models\MailAccount;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * A reseller moves one of its clients to another reseller or back to the
 * panel, with or without another plan. It uses the same preview, check and
 * finish steps as a server move, so nothing changes before the last step.
 */
final class ClientMove
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AccountLimits $limits,
        private readonly Auditor $audit,
    ) {}

    /**
     * @return array<int, string>
     */
    public function preview(User $actor, User $client, ?User $toReseller, ?Plan $plan): array
    {
        $this->guard($actor, $client, $toReseller, $plan);

        return [
            'Move '.$client->email.' from '.($client->parent?->email ?? 'the panel').' to '.($toReseller?->email ?? 'the panel').'.',
            'Plan: '.($client->plan?->name ?? 'server default').' becomes '.($plan?->name ?? 'server default').'.',
            'Sites: '.Website::query()->where('user_id', $client->id)->count()
                .', databases: '.DatabaseInstance::query()->where('user_id', $client->id)->count()
                .', mailboxes: '.MailAccount::query()->where('user_id', $client->id)->count().'.',
            'A check does not write anything. Start the move to write it.',
        ];
    }

    public function start(User $actor, User $client, ?User $toReseller, ?Plan $plan): AccountTransfer
    {
        $this->guard($actor, $client, $toReseller, $plan);

        $manifest = [
            'from_parent' => $client->parent_id,
            'to_parent' => $toReseller?->id,
            'from_plan' => $client->plan_id,
            'to_plan' => $plan?->id,
            'made_at' => now()->toIso8601String(),
        ];

        $transfer = AccountTransfer::query()->create([
            'user_id' => $client->id,
            'from_server_id' => null,
            'to_server_id' => null,
            'mode' => 'reseller',
            'parts' => ['client'],
            'manifest' => $manifest,
            'status' => 'queued',
        ]);

        $this->audit->record($actor, 'account.move_started', $transfer, [
            'to' => $toReseller?->email ?? 'the panel',
            'plan' => $plan?->name,
        ]);

        return $transfer;
    }

    /**
     * @return array{ok: bool, checks: array<int, array{label: string, ok: bool, message: string}>, checked_at: string}
     */
    public function verify(AccountTransfer $transfer, User $actor): array
    {
        if (! $actor->isAdmin() && $actor->id !== $transfer->user?->parent_id) {
            throw ValidationException::withMessages(['transfer' => 'This move is not yours to check.']);
        }

        $manifest = $transfer->manifest ?? [];
        $target = User::query()->find((int) ($manifest['to_parent'] ?? 0));
        $plan = Plan::query()->find((int) ($manifest['to_plan'] ?? 0));
        $checks = [];

        $checks[] = [
            'label' => 'Target reseller',
            'ok' => $manifest['to_parent'] === null || ($target instanceof User && $target->role === UserRole::Reseller),
            'message' => $manifest['to_parent'] === null ? 'The client goes back to the panel.' : 'The target is '.($target?->email ?? 'gone').'.',
        ];

        if ($target instanceof User) {
            $quota = $this->accounts->clientQuota($target);
            $checks[] = [
                'label' => 'Client slots of the target',
                'ok' => $quota['used'] < $quota['quota'],
                'message' => $quota['used'].' of '.$quota['quota'].' slots are used.',
            ];
        }

        $checks[] = [
            'label' => 'Plan',
            'ok' => $manifest['to_plan'] === null || $plan instanceof Plan,
            'message' => $plan instanceof Plan ? 'The plan is '.$plan->name.'.' : 'The plan is the server default.',
        ];

        $result = [
            'ok' => collect($checks)->every(static fn (array $check): bool => $check['ok']),
            'checks' => $checks,
            'checked_at' => now()->toIso8601String(),
        ];

        $manifest['verification'] = $result;
        $transfer->forceFill(['manifest' => $manifest])->save();

        return $result;
    }

    public function complete(AccountTransfer $transfer, User $actor): AccountTransfer
    {
        $verification = $this->verify($transfer, $actor);

        if (! $verification['ok']) {
            throw ValidationException::withMessages(['transfer' => 'The check found a problem. Fix it before the move is finished.']);
        }

        $client = $transfer->user;
        $manifest = $transfer->manifest ?? [];

        if (! $client instanceof User) {
            throw ValidationException::withMessages(['transfer' => 'The client of this move is gone.']);
        }

        $client->forceFill([
            'parent_id' => $manifest['to_parent'] ?? null,
            'plan_id' => $manifest['to_plan'] ?? null,
        ])->save();

        $transfer->forceFill(['status' => 'done', 'completed_at' => now()])->save();

        $this->audit->record($actor, 'account.moved', $client, [
            'to' => $transfer->manifest['to_parent'] ?? null,
            'plan' => $transfer->manifest['to_plan'] ?? null,
        ]);

        return $transfer;
    }

    private function guard(User $actor, User $client, ?User $toReseller, ?Plan $plan): void
    {
        if (! $actor->isAdmin() && ! $this->accounts->canManage($actor, $client)) {
            throw ValidationException::withMessages(['client' => 'This client is not yours to move.']);
        }

        if ($toReseller !== null && $toReseller->is($client)) {
            throw ValidationException::withMessages(['to_user_id' => 'A client cannot be its own reseller.']);
        }

        if ($toReseller !== null && $toReseller->role !== UserRole::Reseller) {
            throw ValidationException::withMessages(['to_user_id' => 'Pick an account with the reseller role.']);
        }

        if ($toReseller !== null && $toReseller->isSuspended()) {
            throw ValidationException::withMessages(['to_user_id' => 'That reseller is suspended.']);
        }

        if ($toReseller === null && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['to_user_id' => 'Only an administrator can move a client back to the panel.']);
        }

        if ($toReseller !== null && $toReseller->id === $client->parent_id) {
            throw ValidationException::withMessages(['to_user_id' => 'The client is already with this reseller.']);
        }

        if ($toReseller !== null) {
            $quota = $this->accounts->clientQuota($toReseller);

            if ($quota['used'] >= $quota['quota']) {
                throw ValidationException::withMessages(['to_user_id' => 'That reseller has no client slot free.']);
            }
        }

        if ($plan instanceof Plan && $toReseller !== null) {
            foreach (AccountLimits::KEYS as $key) {
                $wanted = $plan->limitFor($key);

                if ($wanted !== null && $wanted > $this->limits->limit($toReseller, $key)) {
                    throw ValidationException::withMessages(['plan_id' => 'The plan is bigger than the limits of the target reseller.']);
                }
            }
        }
    }
}
