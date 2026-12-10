<?php

namespace App\Http\Controllers\Reseller;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reseller\ClientRequest;
use App\Models\Plan;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLimits;
use App\Services\AccountService;
use App\Services\ClientMove;
use App\Services\Impersonation;
use App\Services\PlanChange;
use App\Services\ResellerPool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request, ResellerPool $pool): Response
    {
        $actor = $this->currentUser($request);

        $clients = $this->accounts->manageable($actor)
            ->with('plan')
            ->withCount(['websites', 'databases', 'mailAccounts', 'ftpAccounts'])
            ->orderBy('username')
            ->get();

        return Inertia::render('reseller/Clients', [
            'clients' => $clients->map(fn (User $client): array => $this->row($client))->values(),
            'quota' => $this->accounts->clientQuota($actor),
            'pool' => $pool->summary($actor),
            'plans' => $this->accounts->assignablePlans($actor),
            'summary' => [
                'clients' => $clients->count(),
                'suspended' => $clients->filter(fn (User $client): bool => $client->isSuspended())->count(),
                'websites' => (int) $clients->sum(fn (User $client): int => (int) $client->getAttribute('websites_count')),
            ],
            'defaults' => [
                'websites' => (int) config('panel.limits.websites'),
                'databases' => (int) config('panel.limits.databases'),
                'mailboxes' => (int) config('panel.limits.emails'),
                'ftp_accounts' => (int) config('panel.limits.ftp_accounts'),
                'disk_mb' => (int) config('panel.limits.disk_mb'),
            ],
        ]);
    }

    /**
     * One client: its use against its limits, its sites and its plan.
     */
    public function show(Request $request, User $client, AccountLimits $limits): Response
    {
        $this->ensureOwned($request, $client);
        $actor = $this->currentUser($request);
        $client->loadMissing('plan');

        return Inertia::render('reseller/ClientShow', [
            'client' => $this->row($client),
            'parent' => $client->parent?->email,
            'resellers' => User::query()
                ->where('role', UserRole::Reseller->value)
                ->whereKeyNot($actor->id)
                ->whereNull('suspended_at')
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $reseller): array => [
                    'id' => $reseller->id,
                    'label' => $reseller->name.' ('.$reseller->email.')',
                ])->values(),
            'limits' => $limits->summary($client),
            'sites' => Website::query()
                ->where('user_id', $client->id)
                ->orderBy('domain')
                ->get(['id', 'domain', 'status'])
                ->map(fn (Website $site): array => [
                    'id' => $site->id,
                    'domain' => $site->domain,
                    'status' => $site->status->value,
                ])->values(),
            'plans' => $this->accounts->assignablePlans($actor),
            'quota' => $this->accounts->clientQuota($actor),
        ]);
    }

    public function plan(Request $request, User $client, PlanChange $plans): RedirectResponse
    {
        $this->ensureOwned($request, $client);

        $data = $request->validate(['plan_id' => ['required', 'integer', 'exists:plans,id']]);

        try {
            $result = $plans->change(
                $this->currentUser($request),
                $client,
                Plan::query()->findOrFail((int) $data['plan_id']),
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $client->email.' is now on '.($result['user']->plan?->name ?? 'no plan').'.');
    }

    /**
     * Show what a move would change. Nothing is written.
     */
    public function movePreview(Request $request, User $client, ClientMove $move): RedirectResponse
    {
        $this->ensureOwned($request, $client);

        try {
            $lines = $move->preview($this->currentUser($request), $client, $this->targetReseller($request), $this->targetPlan($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()
            ->with('info', 'Nothing was moved. This is the plan for '.$client->email.'.')
            ->with('dryRun', $lines);
    }

    /**
     * Move a client to another reseller, or back to the panel.
     */
    public function move(Request $request, User $client, ClientMove $move): RedirectResponse
    {
        $this->ensureOwned($request, $client);
        $actor = $this->currentUser($request);
        $target = $this->targetReseller($request);

        try {
            $transfer = $move->start($actor, $client, $target, $this->targetPlan($request));
            $check = $move->verify($transfer, $actor);

            if (! $check['ok']) {
                $reason = collect($check['checks'])->firstWhere('ok', false);

                return back()->with('error', 'The check found a problem: '.($reason['message'] ?? 'read the plan again.'));
            }

            $move->complete($transfer, $actor);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', $client->email.' is now with '.($target?->email ?? 'the panel').'.');
    }

    public function store(ClientRequest $request): RedirectResponse
    {
        $client = $this->accounts->create($this->currentUser($request), $request->validated());

        return to_route('reseller.clients.index')
            ->with('success', 'Client '.$client->username.' was created.');
    }

    public function update(ClientRequest $request, User $client): RedirectResponse
    {
        $this->ensureOwned($request, $client);

        $this->accounts->update($this->currentUser($request), $client, $request->validated());

        return to_route('reseller.clients.index')
            ->with('success', 'Client '.$client->username.' was saved.');
    }

    public function status(Request $request, User $client): RedirectResponse
    {
        $this->ensureOwned($request, $client);
        $actor = $this->currentUser($request);

        if ($client->isSuspended()) {
            $this->accounts->activate($actor, $client);

            return back()->with('success', $client->email.' is active again.');
        }

        $this->accounts->suspend($actor, $client);

        return back()->with('success', $client->email.' is suspended.');
    }

    public function password(Request $request, User $client): RedirectResponse
    {
        $this->ensureOwned($request, $client);
        $password = Str::password(16, symbols: true);

        $this->accounts->changePassword($this->currentUser($request), $client, $password);

        return back()
            ->with('success', 'New password for '.$client->username.'.')
            ->with('secret', $password);
    }

    /**
     * Work in a client's panel without knowing its password. The audit log
     * keeps both names, and the banner leads back to the reseller account.
     */
    public function login(Request $request, User $client, Impersonation $impersonation): RedirectResponse
    {
        $this->ensureOwned($request, $client);
        $actor = $this->currentUser($request);

        if ($actor->is($client)) {
            return back()->with('error', 'You are already signed in as this account.');
        }

        if ($client->isSuspended()) {
            return back()->with('error', $client->email.' is suspended. Reactivate it first.');
        }

        $impersonation->start($request, $actor, $client);

        return to_route('dashboard')->with('success', 'You are now signed in as '.$client->email.'.');
    }

    public function destroy(Request $request, User $client): RedirectResponse
    {
        $this->ensureOwned($request, $client);

        $username = $client->username;
        $this->accounts->delete($this->currentUser($request), $client);

        return back()->with('success', 'Client '.$username.' was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $client): array
    {
        return [
            'id' => $client->id,
            'username' => $client->username,
            'name' => $client->name,
            'email' => $client->email,
            'suspended' => $client->isSuspended(),
            'planId' => $client->plan_id,
            'planName' => $client->plan?->name,
            'limits' => [
                'websites' => (int) ($client->plan?->max_websites ?? config('panel.limits.websites')),
                'databases' => (int) ($client->plan?->max_databases ?? config('panel.limits.databases')),
                'mailboxes' => (int) ($client->plan?->max_mailboxes ?? config('panel.limits.emails')),
                'ftp_accounts' => (int) ($client->plan?->max_ftp_accounts ?? config('panel.limits.ftp_accounts')),
                'disk_mb' => (int) ($client->plan?->max_disk_mb ?? config('panel.limits.disk_mb')),
            ],
            'counts' => [
                'websites' => (int) $client->getAttribute('websites_count'),
                'databases' => (int) $client->getAttribute('databases_count'),
                'mailboxes' => (int) $client->getAttribute('mail_accounts_count'),
                'ftp_accounts' => (int) $client->getAttribute('ftp_accounts_count'),
            ],
            'createdAt' => $client->created_at?->format('M j, Y'),
        ];
    }

    private function ensureOwned(Request $request, User $client): void
    {
        abort_unless($this->accounts->canManage($this->currentUser($request), $client), 404);
    }

    private function targetReseller(Request $request): ?User
    {
        $id = (int) $request->input('to_user_id', 0);

        return $id > 0 ? User::query()->find($id) : null;
    }

    private function targetPlan(Request $request): ?Plan
    {
        $id = (int) $request->input('plan_id', 0);

        return $id > 0 ? Plan::query()->find($id) : null;
    }
}
