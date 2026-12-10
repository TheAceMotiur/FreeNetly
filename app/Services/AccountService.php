<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Enums\UserRole;
use App\Enums\WebServerEngine;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Models\Website;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates and changes client accounts for an administrator or a reseller.
 *
 * One rule set is used by the panel, the REST API and the WHM-compatible API:
 * a reseller reaches only its own clients, may not give a client more than it
 * has itself, and may not pass its client quota.
 */
final class AccountService
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly StackManager $stacks,
        private readonly PanelMailer $mailer,
        private readonly SecurityGuard $security,
        private readonly WebhookDispatcher $webhooks,
    ) {}

    /**
     * @return Builder<User>
     */
    public function manageable(User $actor): Builder
    {
        if ($actor->isAdmin()) {
            return User::query();
        }

        if ($actor->isReseller()) {
            return User::query()->where('parent_id', $actor->id);
        }

        return User::query()->whereKey($actor->id);
    }

    public function find(User $actor, string|int $key): ?User
    {
        $key = trim((string) $key);

        if ($key === '') {
            return null;
        }

        return $this->manageable($actor)
            ->where(function (Builder $query) use ($key): void {
                if (ctype_digit($key)) {
                    $query->whereKey((int) $key);
                }

                $query->orWhere('username', $key)->orWhere('email', $key);
            })
            ->first();
    }

    public function canManage(User $actor, User $target): bool
    {
        if ($actor->isAdmin()) {
            return true;
        }

        if ($actor->isReseller()) {
            return (int) $target->parent_id === $actor->id;
        }

        return $actor->is($target);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(User $actor, array $data): User
    {
        if (! $actor->canCreateClients()) {
            throw ValidationException::withMessages([
                'account' => 'This account may not create client accounts.',
            ]);
        }

        $this->ensureClientQuota($actor);

        $email = strtolower(trim((string) ($data['email'] ?? '')));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['email' => 'A valid e-mail address is required.']);
        }

        if (User::query()->where('email', $email)->exists()) {
            throw ValidationException::withMessages(['email' => 'This e-mail address already has an account.']);
        }

        $plan = $this->resolvePlan($actor, $data['plan_id'] ?? $data['plan'] ?? null);
        $this->ensurePlanAllowed($actor, $plan);
        $this->ensureResellerRoom($actor, $plan);

        $limits = $this->limitsFrom($data['limits'] ?? []);
        $this->ensureLimitsAllowed($actor, $limits);

        $domain = trim((string) ($data['domain'] ?? ''));

        if ($domain !== '') {
            $this->ensureDomainFree($domain);
        }

        $server = $this->serverFor($actor, $data['server_id'] ?? null);
        $this->ensureServerRoom($server);

        $user = DB::transaction(function () use ($actor, $data, $email, $plan, $limits, $domain, $server): User {
            $username = $this->uniqueUsername((string) ($data['username'] ?? Str::before($email, '@')));

            $user = User::query()->create([
                'name' => trim((string) ($data['name'] ?? $username)),
                'email' => $email,
                'username' => $username,
                'password' => (string) ($data['password'] ?? Str::password(16, symbols: true)),
                'role' => UserRole::User,
                'parent_id' => $actor->isReseller() ? $actor->id : ($data['parent_id'] ?? null),
                'plan_id' => $plan?->id,
                'server_id' => $server?->id,
                'suspended_at' => ($data['suspended'] ?? false) ? now() : null,
            ]);

            $this->applyLimits($user, $limits);

            if ($domain !== '') {
                $this->createWebsite($user, $domain);
            }

            $this->log(
                $actor,
                'account.created',
                $user->email.' was created as a client account'.($domain !== '' ? ' for '.$domain : '').'.',
                $user,
                ['username' => $user->username, 'plan' => $plan?->name],
            );

            return $user->fresh(['plan']);
        });

        $this->mailer->welcome($user);
        $this->webhooks->dispatch($actor, 'account.created', $this->payload($user));

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $actor, User $target, array $data): User
    {
        $this->ensureManageable($actor, $target);

        $attributes = [];

        if (array_key_exists('name', $data)) {
            $attributes['name'] = trim((string) $data['name']);
        }

        if (array_key_exists('email', $data)) {
            $email = strtolower(trim((string) $data['email']));

            if ($email !== $target->email && User::query()->where('email', $email)->exists()) {
                throw ValidationException::withMessages(['email' => 'This e-mail address already has an account.']);
            }

            $attributes['email'] = $email;
        }

        if (array_key_exists('plan_id', $data) || array_key_exists('plan', $data)) {
            $plan = $this->resolvePlan($actor, $data['plan_id'] ?? $data['plan'] ?? null);
            $this->ensurePlanAllowed($actor, $plan);
            $this->ensureResellerRoom($actor, $plan, $target);
            $attributes['plan_id'] = $plan?->id;
        }

        if (array_key_exists('suspended', $data)) {
            $attributes['suspended_at'] = $data['suspended'] ? ($target->suspended_at ?? now()) : null;
        }

        if (array_key_exists('server_id', $data) && $actor->isAdmin()) {
            $server = $this->serverFor($actor, $data['server_id']);

            if ($server !== null && ! $server->is($target->server)) {
                $this->ensureServerRoom($server);
            }

            $attributes['server_id'] = $server?->id;
        }

        if (array_key_exists('limits', $data) && is_array($data['limits'])) {
            $limits = $this->limitsFrom($data['limits']);
            $this->ensureLimitsAllowed($actor, $limits);

            foreach ($limits as $column => $value) {
                $attributes[$column] = $value;
            }
        }

        $target->forceFill($attributes)->save();

        $this->log($actor, 'account.updated', $target->email.' was updated.', $target, ['fields' => array_keys($attributes)]);

        return $target->fresh(['plan']);
    }

    public function suspend(User $actor, User $target, ?string $reason = null): User
    {
        $this->ensureManageable($actor, $target);

        if ($actor->is($target)) {
            throw ValidationException::withMessages(['account' => 'You cannot suspend your own account.']);
        }

        $target->forceFill(['suspended_at' => $target->suspended_at ?? now()])->save();

        $this->log(
            $actor,
            'account.suspended',
            $target->email.' was suspended'.($reason ? ': '.$reason : '.').'.',
            $target,
            ['reason' => $reason],
        );

        $this->webhooks->dispatch($actor, 'account.suspended', $this->payload($target));

        return $target;
    }

    public function activate(User $actor, User $target): User
    {
        $this->ensureManageable($actor, $target);

        $target->forceFill(['suspended_at' => null])->save();

        $this->log($actor, 'account.activated', $target->email.' was reactivated.', $target);
        $this->webhooks->dispatch($actor, 'account.activated', $this->payload($target));

        return $target;
    }

    public function changePassword(User $actor, User $target, string $password): void
    {
        $this->ensureManageable($actor, $target);

        $error = $this->security->passwordError($password);

        if ($error !== null) {
            throw ValidationException::withMessages(['password' => $error]);
        }

        $target->forceFill(['password' => $password])->save();

        $this->log($actor, 'account.password', $actor->email.' set a new password for '.$target->email.'.', $target);
    }

    public function delete(User $actor, User $target, bool $purge = false): void
    {
        $this->ensureManageable($actor, $target);

        if ($actor->is($target)) {
            throw ValidationException::withMessages(['account' => 'You cannot delete your own account.']);
        }

        if ($target->isAdmin()) {
            throw ValidationException::withMessages(['account' => 'An administrator account cannot be deleted here.']);
        }

        $items = $target->websites()->count()
            + $target->databases()->count()
            + $target->mailAccounts()->count()
            + $target->ftpAccounts()->count();

        if ($items > 0 && ! $purge) {
            throw ValidationException::withMessages([
                'account' => $target->email.' still owns '.$items.' item(s). Remove them first, or suspend the account.',
            ]);
        }

        $email = $target->email;

        if ($purge) {
            $target->websites()->delete();
            $target->databases()->delete();
            $target->mailAccounts()->delete();
            $target->ftpAccounts()->delete();
        }

        $target->delete();

        $this->log($actor, 'account.deleted', $email.' was deleted'.($purge ? ' with its items' : '').'.', null, ['email' => $email]);
        $this->webhooks->dispatch($actor, 'account.deleted', ['email' => $email, 'username' => $target->username]);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $account): array
    {
        $account->loadMissing(['plan', 'parent']);

        return [
            'id' => $account->id,
            'username' => $account->username,
            'name' => $account->name,
            'email' => $account->email,
            'role' => $account->role->value,
            'suspended' => $account->isSuspended(),
            'plan' => $account->plan === null ? null : ['id' => $account->plan->id, 'name' => $account->plan->name],
            'reseller' => $account->parent?->username,
            'server' => $account->server?->name,
            'limits' => [
                'websites' => $this->limits->limit($account, 'websites'),
                'databases' => $this->limits->limit($account, 'databases'),
                'mailboxes' => $this->limits->limit($account, 'mailboxes'),
                'ftp_accounts' => $this->limits->limit($account, 'ftp_accounts'),
                'disk_mb' => $this->limits->limit($account, 'disk_mb'),
                'bandwidth_mb' => $this->limits->limit($account, 'bandwidth_mb'),
                'inodes' => $this->limits->limit($account, 'inodes'),
            ],
            'counts' => [
                'websites' => $account->websites()->count(),
                'databases' => $account->databases()->count(),
                'mailboxes' => $account->mailAccounts()->count(),
                'ftp_accounts' => $account->ftpAccounts()->count(),
            ],
            'domains' => $account->websites()->orderBy('domain')->pluck('domain')->all(),
            'created_at' => $account->created_at?->toIso8601String(),
        ];
    }

    /**
     * Plans this actor may give to a client.
     *
     * @return array<int, array{id: int, name: string, limits: array<string, int|null>, assignable: bool}>
     */
    public function assignablePlans(User $actor): array
    {
        return Plan::query()
            ->where(fn (Builder $query) => $query->whereNull('owner_id')->orWhere('owner_id', $actor->id))
            ->orderBy('name')
            ->get()
            ->map(function (Plan $plan) use ($actor): array {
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
                    'limits' => [
                        'websites' => $plan->max_websites,
                        'databases' => $plan->max_databases,
                        'mailboxes' => $plan->max_mailboxes,
                        'ftp_accounts' => $plan->max_ftp_accounts,
                        'disk_mb' => $plan->max_disk_mb,
                        'bandwidth_mb' => $plan->max_bandwidth_mb,
                        'inodes' => $plan->max_inodes,
                    ],
                    'assignable' => $assignable,
                ];
            })->all();
    }

    /**
     * @return array{used: int, quota: int}
     */
    public function clientQuota(User $actor): array
    {
        if (! $actor->isReseller()) {
            return ['used' => 0, 'quota' => 0];
        }

        return [
            'used' => $actor->clients()->count(),
            'quota' => $actor->clientQuota(),
        ];
    }

    private function serverFor(User $actor, mixed $value): ?Server
    {
        if (! $actor->isAdmin()) {
            return $actor->server_id === null ? Server::default() : $actor->server;
        }

        if ($value === null || $value === '') {
            return Server::default();
        }

        $server = Server::query()->find((int) $value);

        if (! $server instanceof Server) {
            throw ValidationException::withMessages(['server_id' => 'No server matches this number.']);
        }

        return $server;
    }

    private function ensureServerRoom(?Server $server): void
    {
        if ($server instanceof Server && $server->isFull()) {
            throw ValidationException::withMessages([
                'server_id' => 'The server '.$server->name.' reached its limit of '.$server->max_accounts.' accounts.',
            ]);
        }
    }

    private function ensureManageable(User $actor, User $target): void
    {
        if (! $this->canManage($actor, $target)) {
            throw ValidationException::withMessages(['account' => 'This account is not yours to manage.']);
        }
    }

    private function resolvePlan(User $actor, mixed $value): ?Plan
    {
        if ($value instanceof Plan) {
            return $value;
        }

        if ($value === null || $value === '') {
            return null;
        }

        $plan = ctype_digit((string) $value)
            ? Plan::query()->find((int) $value)
            : Plan::query()->where('name', (string) $value)->first();

        if (! $plan instanceof Plan) {
            throw ValidationException::withMessages([
                'plan_id' => 'No plan matches '.(string) $value.'.',
            ]);
        }

        return $plan;
    }

    private function ensureClientQuota(User $actor): void
    {
        if (! $actor->isReseller()) {
            return;
        }

        if ($actor->clients()->count() >= $actor->clientQuota()) {
            throw ValidationException::withMessages([
                'account' => 'This reseller reached its limit of '.$actor->clientQuota().' client accounts.',
            ]);
        }
    }

    private function ensurePlanAllowed(User $actor, ?Plan $plan): void
    {
        if ($plan === null || $actor->isAdmin()) {
            return;
        }

        foreach (AccountLimits::KEYS as $key) {
            $planLimit = $plan->limitFor($key);
            $ownLimit = $this->limits->limit($actor, $key);

            if ($planLimit !== null && $planLimit > $ownLimit) {
                throw ValidationException::withMessages([
                    'plan_id' => 'The plan '.$plan->name.' gives more '.$key.' than this reseller has ('.$ownLimit.').',
                ]);
            }
        }
    }

    /**
     * The sum of all client plans may not pass what the reseller owns, so one
     * reseller cannot sell more disk or mail than the server gave it.
     */
    private function ensureResellerRoom(User $actor, ?Plan $plan, ?User $target = null): void
    {
        if (! $actor->isReseller() || $plan === null) {
            return;
        }

        $clients = $actor->clients()
            ->when($target !== null, fn (Builder $query) => $query->whereKeyNot($target->getKey()))
            ->get();

        foreach (AccountLimits::KEYS as $key) {
            $own = $this->limits->limit($actor, $key);
            $adding = $plan->limitFor($key);

            if ($own <= 0 || $adding === null) {
                continue;
            }

            $sold = (int) $clients->sum(fn (User $client): int => $this->limits->limit($client, $key));

            if ($sold + $adding > $own) {
                throw ValidationException::withMessages([
                    'plan_id' => 'This plan would sell '.($sold + $adding).' '.$key.' in total, but you have '.$own.'. Choose a smaller plan or free some room first.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $limits
     */
    private function ensureLimitsAllowed(User $actor, array $limits): void
    {
        if ($actor->isAdmin()) {
            return;
        }

        foreach ($limits as $column => $value) {
            if ($value === null) {
                continue;
            }

            $key = array_search($column, AccountLimits::COLUMNS, true);
            $ownLimit = $key === false ? 0 : $this->limits->limit($actor, $key);

            if ($value > $ownLimit) {
                throw ValidationException::withMessages([
                    'limits' => 'A client may not get more '.$key.' than the reseller has.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $limits
     * @return array<string, int|null>
     */
    private function limitsFrom(array $limits): array
    {
        $columns = [];

        foreach (AccountLimits::COLUMNS as $key => $column) {
            if (! array_key_exists($key, $limits)) {
                continue;
            }

            $value = $limits[$key];
            $columns[$column] = $value === null || $value === '' ? null : max(0, (int) $value);
        }

        return $columns;
    }

    /**
     * @param  array<string, int|null>  $limits
     */
    private function applyLimits(User $user, array $limits): void
    {
        if ($limits !== []) {
            $user->forceFill($limits)->save();
        }
    }

    private function uniqueUsername(string $source): string
    {
        $base = substr(preg_replace('/[^a-z0-9]/', '', strtolower($source)) ?: 'client', 0, 14);

        if (preg_match('/^[a-z]/', $base) !== 1) {
            $base = 'u'.$base;
        }

        $candidate = $base;
        $suffix = 1;

        while (User::query()->where('username', $candidate)->exists()) {
            $candidate = substr($base, 0, 12).$suffix;
            $suffix++;
        }

        return $candidate;
    }

    private function ensureDomainFree(string $domain): void
    {
        if (preg_match('/^(?!-)[a-z0-9-]{1,63}(\.(?!-)[a-z0-9-]{1,63})+$/i', $domain) !== 1) {
            throw ValidationException::withMessages(['domain' => 'Use a domain name such as example.com.']);
        }

        if (Website::query()->where('domain', $domain)->exists()) {
            throw ValidationException::withMessages(['domain' => 'The domain '.$domain.' is already on this server.']);
        }
    }

    private function createWebsite(User $user, string $domain): Website
    {
        $phpVersion = $this->stacks->phpVersions()[0] ?? (string) config('panel.php_versions.0');

        return Website::query()->create([
            'user_id' => $user->id,
            'domain' => $domain,
            'engine' => WebServerEngine::Apache,
            'document_root' => app(AccountHome::class)->documentRoot($user, $domain),
            'php_version' => $phpVersion,
            'port' => 80,
            'ssl_enabled' => true,
            'force_https' => true,
            'gzip_enabled' => true,
            'status' => ResourceStatus::Active,
            'owner' => $user->name,
        ]);
    }

    /**
     * @param  array<string, mixed>  $properties
     */
    private function log(User $actor, string $action, string $description, ?User $subject = null, array $properties = []): void
    {
        ActivityLog::record($action, $description, $subject, $properties, $actor->email, $actor->id);
    }
}
