<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A signed HTTP bridge for WHMCS. It makes and stops accounts and reports use,
 * so a billing system can provision without a person.
 *
 * The caller signs the raw body with the shared secret. A clock window of five
 * minutes stops a replayed request.
 */
class WhmcsBridge
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly Auditor $audit,
    ) {}

    public function verify(string $body, ?string $signature, ?string $timestamp): void
    {
        $secret = (string) config('panel.whmcs.secret');

        if ($secret === '') {
            throw ValidationException::withMessages(['signature' => 'Set WHMCS_SHARED_SECRET before you use this bridge.']);
        }

        if ($signature === null || $timestamp === null || abs(now()->timestamp - (int) $timestamp) > 300) {
            throw ValidationException::withMessages(['signature' => 'The request is old or has no signature.']);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $secret);

        if (! hash_equals($expected, strtolower($signature))) {
            throw ValidationException::withMessages(['signature' => 'The signature does not match the body.']);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function handle(string $action, array $payload, User $actor): array
    {
        return match ($action) {
            'create' => $this->create($payload, $actor),
            'suspend' => $this->status($payload, true, $actor),
            'unsuspend' => $this->status($payload, false, $actor),
            'terminate' => $this->terminate($payload, $actor),
            'usage' => $this->usage($payload),
            'package' => $this->package($payload, $actor),
            default => throw ValidationException::withMessages(['action' => 'Use create, suspend, unsuspend, terminate, usage or package.']),
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function create(array $payload, User $actor): array
    {
        $email = strtolower(trim((string) ($payload['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'Use a valid e-mail address.']);
        }

        $user = User::query()->where('email', $email)->first();

        if ($user instanceof User) {
            return ['id' => $user->id, 'username' => $user->username, 'status' => 'exists'];
        }

        $user = User::query()->create([
            'name' => trim((string) ($payload['name'] ?? 'WHMCS client')),
            'email' => $email,
            'password' => Hash::make(Str::password(24)),
            'role' => 'user',
            'parent_id' => $actor->isReseller() ? $actor->id : null,
            'plan_id' => filled($payload['plan_id'] ?? null) ? (int) $payload['plan_id'] : null,
        ]);

        $this->audit->record($actor, 'whmcs.create', $user, ['source' => 'whmcs']);

        return ['id' => $user->id, 'username' => $user->username, 'status' => 'created'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function status(array $payload, bool $suspend, User $actor): array
    {
        $user = $this->find($payload);
        $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();
        $this->audit->record($actor, $suspend ? 'whmcs.suspend' : 'whmcs.unsuspend', $user);

        return ['id' => $user->id, 'status' => $suspend ? 'suspended' : 'active'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function terminate(array $payload, User $actor): array
    {
        $user = $this->find($payload);
        $user->forceFill(['suspended_at' => now(), 'cancel_at' => now()])->save();
        $this->audit->record($actor, 'whmcs.terminate', $user);

        return ['id' => $user->id, 'status' => 'terminated'];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function usage(array $payload): array
    {
        $user = $this->find($payload);

        return [
            'id' => $user->id,
            'username' => $user->username,
            'limits' => $this->limits->summary($user),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function package(array $payload, User $actor): array
    {
        $user = $this->find($payload);
        $plan = Plan::query()->whereKey((int) ($payload['plan_id'] ?? 0))->first();

        if (! $plan instanceof Plan) {
            throw ValidationException::withMessages(['plan_id' => 'This plan does not exist.']);
        }

        $user->forceFill(['plan_id' => $plan->id])->save();
        $this->audit->record($actor, 'whmcs.package', $user, ['plan' => $plan->name]);

        return ['id' => $user->id, 'plan' => $plan->name];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function find(array $payload): User
    {
        $query = User::query();

        if (filled($payload['email'] ?? null)) {
            $query->where('email', strtolower(trim((string) $payload['email'])));
        } elseif (filled($payload['username'] ?? null)) {
            $query->where('username', (string) $payload['username']);
        } else {
            throw ValidationException::withMessages(['account' => 'Send an email or a username.']);
        }

        $user = $query->first();

        if (! $user instanceof User) {
            throw ValidationException::withMessages(['account' => 'No account matches this request.']);
        }

        return $user;
    }
}
