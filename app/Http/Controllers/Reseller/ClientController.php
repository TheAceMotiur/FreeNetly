<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Http\Requests\Reseller\ClientRequest;
use App\Models\User;
use App\Services\AccountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ClientController extends Controller
{
    public function __construct(private readonly AccountService $accounts) {}

    public function index(Request $request): Response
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
}
