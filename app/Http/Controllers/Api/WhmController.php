<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\DnsZone;
use App\Models\Plan;
use App\Models\User;
use App\Services\AccountLimits;
use App\Services\AccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * A small, read and write compatible part of WHM API 1.
 *
 * A WHMCS server with the cPanel module calls /json-api/<function> with the
 * header "Authorization: WHM <user>:<token>". The functions below cover the
 * calls a hosting product needs: create, suspend, unsuspend, terminate, change
 * the package, change the password, list accounts, list packages and read one
 * account. Everything else in WHM API 1 is not implemented.
 */
class WhmController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AccountLimits $limits,
    ) {}

    public function version(Request $request): JsonResponse
    {
        return $this->ok('version', [
            'version' => (string) config('panel.version'),
            'panel' => 'FreeNetly',
            'token' => $this->tokenName($request),
        ]);
    }

    public function createacct(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->create($this->actor($request), [
                'username' => $request->input('username'),
                'name' => $request->input('name') ?: $request->input('username'),
                'email' => $request->input('contactemail') ?: $request->input('email'),
                'password' => $request->input('password'),
                'domain' => $request->input('domain'),
                'plan' => $request->input('plan') ?: $request->input('pkg'),
            ]);
        } catch (ValidationException $exception) {
            return $this->fail('createacct', $this->firstError($exception));
        }

        return $this->ok('createacct', [
            'user' => $account->username,
            'domain' => $account->websites()->value('domain') ?? (string) $request->input('domain'),
            'package' => $account->plan?->name ?? 'default',
            'ip' => (string) ($request->server('SERVER_ADDR') ?: $request->getHost()),
        ], 'Account Creation Ok');
    }

    public function suspendacct(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->suspend(
                $this->actor($request),
                $this->find($request, (string) ($request->input('user') ?? $request->input('username'))),
                $request->input('reason') === null ? null : (string) $request->input('reason'),
            );
        } catch (ValidationException $exception) {
            return $this->fail('suspendacct', $this->firstError($exception));
        }

        return $this->ok('suspendacct', ['user' => $account->username], 'Account suspended');
    }

    public function unsuspendacct(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->activate(
                $this->actor($request),
                $this->find($request, (string) ($request->input('user') ?? $request->input('username'))),
            );
        } catch (ValidationException $exception) {
            return $this->fail('unsuspendacct', $this->firstError($exception));
        }

        return $this->ok('unsuspendacct', ['user' => $account->username], 'Account unsuspended');
    }

    public function removeacct(Request $request): JsonResponse
    {
        try {
            $account = $this->find($request, (string) ($request->input('username') ?? $request->input('user')));
            $username = $account->username;
            $this->accounts->delete($this->actor($request), $account, purge: true);
        } catch (ValidationException $exception) {
            return $this->fail('removeacct', $this->firstError($exception));
        }

        return $this->ok('removeacct', ['user' => $username], 'Account removed');
    }

    public function changepackage(Request $request): JsonResponse
    {
        try {
            $account = $this->accounts->update($this->actor($request), $this->find($request, (string) $request->input('user')), [
                'plan' => $request->input('pkg') ?: $request->input('plan'),
            ]);
        } catch (ValidationException $exception) {
            return $this->fail('changepackage', $this->firstError($exception));
        }

        return $this->ok('changepackage', [
            'user' => $account->username,
            'package' => $account->plan?->name ?? 'default',
        ], 'Package changed');
    }

    public function passwd(Request $request): JsonResponse
    {
        try {
            $account = $this->find($request, (string) $request->input('user'));
            $this->accounts->changePassword($this->actor($request), $account, (string) $request->input('password'));
        } catch (ValidationException $exception) {
            return $this->fail('passwd', $this->firstError($exception));
        }

        return $this->ok('passwd', ['user' => $account->username], 'Password changed');
    }

    public function listaccts(Request $request): JsonResponse
    {
        $search = $request->filled('search') ? strtolower((string) $request->string('search')) : null;

        $rows = $this->accounts->manageable($this->actor($request))
            ->where('role', 'user')
            ->with(['plan', 'parent'])
            ->orderBy('username')
            ->get()
            ->filter(fn (User $account): bool => $search === null
                || str_contains(strtolower((string) $account->username), $search)
                || str_contains(strtolower($account->email), $search))
            ->map(fn (User $account): array => $this->accountRow($account, $request))
            ->values();

        return $this->ok('listaccts', ['acct' => $rows]);
    }

    public function listpkgs(): JsonResponse
    {
        $rows = Plan::query()->orderBy('name')->get()->map(fn (Plan $plan): array => [
            'name' => $plan->name,
            'plan' => $plan->name,
            'maxsql' => $plan->max_databases ?? 0,
            'maxpop' => $plan->max_mailboxes ?? 0,
            'maxftp' => $plan->max_ftp_accounts ?? 0,
            'quota' => $plan->max_disk_mb ?? 0,
            'maxaddon' => $plan->max_websites ?? 0,
            'featurelist' => 'default',
        ])->values();

        return $this->ok('listpkgs', ['pkg' => $rows]);
    }

    public function modifyacct(Request $request): JsonResponse
    {
        try {
            $account = $this->find($request, (string) $request->input('user'));

            $attributes = [];

            if ($request->filled('diskquota')) {
                $attributes['max_disk_mb'] = max(0, (int) $request->input('diskquota'));
            }

            if ($request->filled('bwlimit')) {
                $attributes['max_bandwidth_mb'] = max(0, (int) $request->input('bwlimit'));
            }

            if ($request->filled('maxpop')) {
                $attributes['max_mailboxes'] = max(0, (int) $request->input('maxpop'));
            }

            if ($request->filled('maxsql')) {
                $attributes['max_databases'] = max(0, (int) $request->input('maxsql'));
            }

            if ($request->filled('maxftp')) {
                $attributes['max_ftp_accounts'] = max(0, (int) $request->input('maxftp'));
            }

            if ($attributes !== []) {
                $account->forceFill($attributes)->save();
            }

            if ($request->filled('pkg')) {
                $this->accounts->update($this->actor($request), $account, ['plan' => (string) $request->input('pkg')]);
            }
        } catch (ValidationException $exception) {
            return $this->fail('modifyacct', $this->firstError($exception));
        }

        return $this->ok('modifyacct', ['user' => $account->username], 'Account modified');
    }

    public function editquota(Request $request): JsonResponse
    {
        try {
            $account = $this->find($request, (string) $request->input('user'));
            $account->forceFill(['max_disk_mb' => max(0, (int) $request->input('quota', 0))])->save();
        } catch (ValidationException $exception) {
            return $this->fail('editquota', $this->firstError($exception));
        }

        return $this->ok('editquota', ['user' => $account->username], 'Quota changed');
    }

    public function listzones(Request $request): JsonResponse
    {
        $sites = $this->accounts->manageable($this->actor($request))->where('role', 'user')->pluck('id');

        $rows = DnsZone::query()
            ->whereHas('website', fn ($query) => $query->whereIn('user_id', $sites))
            ->with('records')
            ->get()
            ->map(fn (DnsZone $zone): array => [
                'domain' => $zone->domain,
                'zonefile' => $zone->domain.'.zone',
                'records' => $zone->records->count(),
            ])->values();

        return $this->ok('listzones', ['zones' => $rows]);
    }

    public function myprivs(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $token = $request->attributes->get('api_token');

        return $this->ok('myprivs', [
            'user' => $actor->username ?? $actor->email,
            'role' => $actor->role->value,
            'abilities' => $token instanceof ApiToken ? $token->abilities : [],
            'can_create_accounts' => $actor->canCreateClients(),
        ]);
    }

    public function accountsummary(Request $request): JsonResponse
    {
        try {
            $account = $this->find($request, (string) $request->input('user'));
        } catch (ValidationException $exception) {
            return $this->fail('accountsummary', $this->firstError($exception));
        }

        return $this->ok('accountsummary', [
            ...$this->accountRow($account, $request),
            'usage' => $this->limits->summary($account),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function accountRow(User $account, Request $request): array
    {
        return [
            'user' => $account->username,
            'domain' => $account->websites()->orderBy('domain')->value('domain') ?? '',
            'plan' => $account->plan?->name ?? 'default',
            'package' => $account->plan?->name ?? 'default',
            'suspended' => $account->isSuspended() ? 1 : 0,
            'email' => $account->email,
            'ip' => (string) ($request->server('SERVER_ADDR') ?: $request->getHost()),
            'diskused' => $this->limits->used($account, 'disk_mb'),
            'disklimit' => $this->limits->limit($account, 'disk_mb'),
            'bandwidthused' => $this->limits->used($account, 'bandwidth_mb'),
            'bandwidthlimit' => $this->limits->limit($account, 'bandwidth_mb'),
            'startdate' => $account->created_at?->format('Y-m-d') ?? '',
            'owner' => $account->parent?->username ?? 'root',
        ];
    }

    private function find(Request $request, string $key): User
    {
        $account = $this->accounts->find($this->actor($request), $key);

        if ($account === null) {
            throw ValidationException::withMessages([
                'user' => 'No account named '.$key.' is yours to manage.',
            ]);
        }

        return $account;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'No API account is signed in.');

        return $user;
    }

    private function tokenName(Request $request): ?string
    {
        $token = $request->attributes->get('api_token');

        return $token instanceof ApiToken ? $token->name : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ok(string $command, array $data = [], string $reason = 'OK'): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'metadata' => [
                'command' => $command,
                'reason' => $reason,
                'result' => 1,
                'version' => 1,
            ],
        ]);
    }

    private function fail(string $command, string $reason): JsonResponse
    {
        return response()->json([
            'metadata' => [
                'command' => $command,
                'reason' => $reason,
                'result' => 0,
                'version' => 1,
            ],
        ]);
    }

    private function firstError(ValidationException $exception): string
    {
        return (string) collect($exception->errors())->flatten()->first();
    }
}
