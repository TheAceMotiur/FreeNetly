<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AccountLimits;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AccountController extends Controller
{
    public function __construct(
        private readonly AccountService $accounts,
        private readonly AccountLimits $limits,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $actor = $this->actor($request);
        $query = $this->accounts->manageable($actor)->with('plan')->orderBy('username');

        if ($request->filled('search')) {
            $term = '%'.trim((string) $request->string('search')).'%';
            $query->where(fn (Builder $inner) => $inner
                ->where('username', 'like', $term)
                ->orWhere('email', 'like', $term)
                ->orWhere('name', 'like', $term));
        }

        if ($request->filled('suspended')) {
            $request->boolean('suspended')
                ? $query->whereNotNull('suspended_at')
                : $query->whereNull('suspended_at');
        }

        $perPage = max(1, min(100, $request->integer('per_page', 25)));
        $page = $query->paginate($perPage);

        return response()->json([
            'data' => collect($page->items())
                ->map(fn (User $account): array => $this->accounts->payload($account))
                ->values(),
            'meta' => [
                'page' => $page->currentPage(),
                'per_page' => $page->perPage(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'username' => ['nullable', 'string', 'min:3', 'max:32', 'regex:/^[a-z0-9]+$/i'],
            'name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:254'],
            'password' => ['required', 'string', 'min:8', 'max:120'],
            'domain' => ['nullable', 'string', 'max:253'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'plan' => ['nullable', 'string', 'max:80'],
            'suspended' => ['boolean'],
            'server_id' => ['nullable', 'integer', 'exists:servers,id'],
            'limits' => ['array'],
            'limits.websites' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.databases' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.bandwidth_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.inodes' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $account = $this->accounts->create($this->actor($request), $data);

        return response()->json(['data' => $this->accounts->payload($account)], 201);
    }

    public function show(Request $request, string $account): JsonResponse
    {
        $found = $this->find($request, $account);

        return response()->json(['data' => $this->accounts->payload($found)]);
    }

    public function update(Request $request, string $account): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'email' => ['sometimes', 'string', 'email', 'max:254'],
            'plan_id' => ['nullable', 'integer', 'exists:plans,id'],
            'plan' => ['nullable', 'string', 'max:80'],
            'suspended' => ['sometimes', 'boolean'],
            'server_id' => ['nullable', 'integer', 'exists:servers,id'],
            'limits' => ['sometimes', 'array'],
            'limits.websites' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.databases' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.bandwidth_mb' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'limits.inodes' => ['nullable', 'integer', 'min:0', 'max:100000000'],
        ]);

        $updated = $this->accounts->update($this->actor($request), $this->find($request, $account), $data);

        return response()->json(['data' => $this->accounts->payload($updated)]);
    }

    public function suspend(Request $request, string $account): JsonResponse
    {
        $suspended = $this->accounts->suspend(
            $this->actor($request),
            $this->find($request, $account),
            $request->input('reason') === null ? null : (string) $request->input('reason'),
        );

        return response()->json(['data' => $this->accounts->payload($suspended)]);
    }

    public function unsuspend(Request $request, string $account): JsonResponse
    {
        $active = $this->accounts->activate($this->actor($request), $this->find($request, $account));

        return response()->json(['data' => $this->accounts->payload($active)]);
    }

    public function password(Request $request, string $account): JsonResponse
    {
        $data = $request->validate([
            'password' => ['required', 'string', 'min:8', 'max:120'],
        ]);

        $target = $this->find($request, $account);
        $this->accounts->changePassword($this->actor($request), $target, $data['password']);

        return response()->json(['data' => ['username' => $target->username, 'password_changed' => true]]);
    }

    public function destroy(Request $request, string $account): JsonResponse
    {
        $target = $this->find($request, $account);
        $this->accounts->delete($this->actor($request), $target, purge: true);

        return response()->json(null, 204);
    }

    public function usage(Request $request, string $account): JsonResponse
    {
        $target = $this->find($request, $account);

        return response()->json([
            'data' => [
                'username' => $target->username,
                'usage' => $this->limits->summary($target),
            ],
        ]);
    }

    private function find(Request $request, string $key): User
    {
        $account = $this->accounts->find($this->actor($request), $key);
        abort_if($account === null, 404, 'No account with that name or id is yours to manage.');

        return $account;
    }

    private function actor(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401, 'No API account is signed in.');

        return $user;
    }
}
