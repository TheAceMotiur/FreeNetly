<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UserRequest;
use App\Models\ActivityLog;
use App\Models\LoginEvent;
use App\Models\Plan;
use App\Models\Server;
use App\Models\User;
use App\Services\AccountHome;
use App\Services\AccountLimits;
use App\Services\Impersonation;
use App\Services\TwoFactorService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly AccountLimits $limits) {}

    public function index(Request $request): Response
    {
        $filters = $this->filters($request);
        $users = $this->query($filters)
            ->with(['plan', 'parent'])
            ->withCount(['websites', 'databases', 'mailAccounts', 'ftpAccounts', 'clients'])
            ->paginate(12)
            ->withQueryString()
            ->through(fn (User $user): array => $this->row($user));

        return Inertia::render('admin/Users', [
            'users' => $users->items(),
            'filters' => $filters,
            'pagination' => [
                'page' => $users->currentPage(),
                'lastPage' => $users->lastPage(),
                'total' => $users->total(),
                'from' => $users->firstItem(),
                'to' => $users->lastItem(),
            ],
            'plans' => Plan::query()->orderBy('name')->get()->map(fn (Plan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'limits' => $this->limits->planDefaults($plan),
            ])->values(),
            'defaults' => [
                'websites' => (int) config('panel.limits.websites'),
                'databases' => (int) config('panel.limits.databases'),
                'mailboxes' => (int) config('panel.limits.emails'),
                'ftp_accounts' => (int) config('panel.limits.ftp_accounts'),
                'disk_mb' => (int) config('panel.limits.disk_mb'),
            ],
            'summary' => [
                'users' => User::query()->count(),
                'admins' => User::query()->where('role', UserRole::Admin->value)->count(),
                'resellers' => User::query()->where('role', UserRole::Reseller->value)->count(),
                'suspended' => User::query()->whereNotNull('suspended_at')->count(),
                'plans' => Plan::query()->count(),
            ],
            'resellers' => User::query()
                ->where('role', UserRole::Reseller->value)
                ->orderBy('name')
                ->get(['id', 'name', 'email'])
                ->map(fn (User $reseller): array => [
                    'id' => $reseller->id,
                    'name' => $reseller->name,
                    'email' => $reseller->email,
                ])->values(),
            'servers' => Server::query()
                ->withCount('accounts')
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get()
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'hostname' => $server->hostname,
                    'isDefault' => $server->is_default,
                    'accounts' => (int) $server->getAttribute('accounts_count'),
                    'maxAccounts' => $server->max_accounts,
                ])->values(),
            'selfId' => $this->currentUser($request)->id,
        ]);
    }

    public function show(Request $request, User $user, TwoFactorService $twoFactor): Response
    {
        $user->load(['plan', 'parent']);
        $actor = $this->currentUser($request);

        return Inertia::render('admin/UserDetail', [
            'account' => [
                ...$this->row($user),
                'planId' => $user->plan_id,
                'planName' => $user->planName(),
                'lastLogin' => $user->last_login_at?->format('M j, Y g:i A'),
                'lastLoginAgo' => $user->last_login_at?->diffForHumans(),
                'createdAt' => $user->created_at?->format('M j, Y'),
            ],
            'limits' => $this->limits->summary($user),
            'resources' => [
                'websites' => $user->websites()->orderBy('domain')->get()->map(fn ($site): array => [
                    'id' => $site->id,
                    'name' => $site->domain,
                    'status' => $site->status->label(),
                    'detail' => 'PHP '.$site->php_version,
                ])->values(),
                'databases' => $user->databases()->orderBy('name')->get()->map(fn ($database): array => [
                    'id' => $database->id,
                    'name' => $database->name,
                    'status' => $database->status->label(),
                    'detail' => $database->size_mb.' MB',
                ])->values(),
                'mailboxes' => $user->mailAccounts()->orderBy('email')->get()->map(fn ($mail): array => [
                    'id' => $mail->id,
                    'name' => $mail->email,
                    'status' => $mail->status->label(),
                    'detail' => $mail->quota_mb.' MB quota',
                ])->values(),
                'ftp' => $user->ftpAccounts()->orderBy('username')->get()->map(fn ($ftp): array => [
                    'id' => $ftp->id,
                    'name' => $ftp->username,
                    'status' => $ftp->status->label(),
                    'detail' => $ftp->protocol->label(),
                ])->values(),
            ],
            'activity' => $this->activityFor($user),
            'logins' => $this->loginsFor($user),
            'sessions' => $this->sessionsFor($user),
            'selfId' => $actor->id,
            'isSelf' => $actor->is($user),
            'isLastAdmin' => $this->isLastAdmin($user),
            'twoFactor' => $twoFactor->enabled($user),
        ]);
    }

    /**
     * Turn off two-factor sign-in for an account that lost its authenticator.
     * The owner signs in with the password only until they set it up again.
     */
    public function resetTwoFactor(Request $request, User $user, TwoFactorService $twoFactor): RedirectResponse
    {
        $actor = $this->currentUser($request);

        if (! $twoFactor->enabled($user)) {
            return back()->with('info', $user->email.' does not use two-factor sign-in.');
        }

        $twoFactor->disable($user);
        $closed = $this->clearSessions($user);

        ActivityLog::record(
            'user.two-factor-reset',
            $actor->email.' turned off two-factor sign-in for '.$user->email.'.',
            $user,
            ['sessions' => $closed],
            $actor->email,
            $actor->id,
        );

        return back()->with(
            'success',
            'Two-factor sign-in is off for '.$user->email.'.'
                .($closed > 0 ? ' '.$closed.' browser session(s) were ended.' : ' They can sign in with the password only.'),
        );
    }

    /**
     * A one-time link the administrator sends to the account holder, so the
     * password never travels through the administrator.
     */
    public function invite(User $user): Response
    {
        return Inertia::render('admin/Invite', [
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'suspended' => $user->isSuspended(),
            ],
            'link' => URL::temporarySignedRoute('password.setup', now()->addDays(3), ['user' => $user->id]),
            'expiresAt' => now()->addDays(3)->format('M j, Y g:i A'),
        ]);
    }

    /**
     * Let an administrator work in the account without knowing its password.
     */
    public function impersonate(Request $request, User $user, Impersonation $impersonation): RedirectResponse
    {
        $actor = $this->currentUser($request);

        if ($actor->is($user)) {
            return back()->with('error', 'You are already signed in as this account.');
        }

        $impersonation->start($request, $actor, $user);

        return to_route('dashboard')->with('success', 'You are now signed in as '.$user->email.'.');
    }

    /**
     * End every browser session of an account.
     */
    public function sessions(Request $request, User $user): RedirectResponse
    {
        $actor = $this->currentUser($request);
        $closed = $this->clearSessions($user);

        ActivityLog::record(
            'user.sessions',
            $actor->email.' ended '.$closed.' session(s) of '.$user->email.'.',
            $user,
            ['sessions' => $closed],
            $actor->email,
            $actor->id,
        );

        return back()->with('success', $closed.' session(s) of '.$user->email.' were ended.');
    }

    /**
     * Suspend or activate many accounts at once.
     */
    public function bulk(Request $request): RedirectResponse
    {
        $actor = $this->currentUser($request);

        $data = $request->validate([
            'action' => ['required', Rule::in(['suspend', 'activate'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer'],
        ]);

        $suspend = $data['action'] === 'suspend';
        $changed = 0;
        $skipped = 0;

        foreach (User::query()->whereIn('id', $data['ids'])->get() as $user) {
            if ($actor->is($user) || ($suspend && $this->isLastAdmin($user))) {
                $skipped++;

                continue;
            }

            if ($user->isSuspended() === $suspend) {
                continue;
            }

            $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();

            ActivityLog::record(
                $suspend ? 'user.suspended' : 'user.activated',
                $user->email.' was '.($suspend ? 'suspended' : 'reactivated').' by '.$actor->email.' in a bulk change.',
                $user,
                [],
                $actor->email,
                $actor->id,
            );

            $changed++;
        }

        $message = $changed.' account(s) '.($suspend ? 'suspended' : 'reactivated').'.';

        if ($skipped > 0) {
            $message .= ' '.$skipped.' skipped: your own account or the last administrator.';
        }

        return back()->with('success', $message);
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $actor = $this->currentUser($request);

        $user = User::query()->create([
            'name' => (string) $request->string('name'),
            'email' => (string) $request->string('email'),
            'password' => (string) $request->input('password'),
            'role' => $request->enum('role', UserRole::class) ?? UserRole::User,
            'plan_id' => $request->integer('plan_id') ?: null,
            'parent_id' => $request->integer('parent_id') ?: null,
            'server_id' => $request->filled('server_id') ? $request->integer('server_id') : Server::default()?->id,
            'max_accounts' => $request->filled('max_accounts') ? max(0, $request->integer('max_accounts')) : null,
            'suspended_at' => $request->boolean('suspended') ? now() : null,
            ...$this->limitAttributes($request),
        ]);

        $home = app(AccountHome::class)->provision($user);

        ActivityLog::record(
            'user.created',
            $user->email.' was created as '.$user->role->label().'.',
            $user,
            ['linux_user' => $home['status'], 'home' => $user->fresh()?->home_directory],
            $actor->email,
            $actor->id,
        );

        $message = 'Account '.$user->email.' was created.';

        $message .= $home['status'] === 'ok'
            ? ' Linux user '.$user->username.' is ready in '.$user->homePath().'.'
            : ' '.$home['detail'];

        return to_route('admin.users.index')
            ->with('success', $message);
    }

    public function update(UserRequest $request, User $user): RedirectResponse
    {
        $actor = $this->currentUser($request);
        $role = $request->enum('role', UserRole::class) ?? $user->role;
        $suspend = $request->boolean('suspended');

        if ($actor->is($user) && ($role !== UserRole::Admin || $suspend)) {
            return back()->with('error', 'You cannot remove your own administrator rights.');
        }

        if ($role !== UserRole::Admin && $this->isLastAdmin($user)) {
            return back()->with('error', 'This is the last administrator. Give another account admin rights first.');
        }

        $attributes = [
            'name' => (string) $request->string('name'),
            'email' => (string) $request->string('email'),
            'role' => $role,
            'plan_id' => $request->integer('plan_id') ?: null,
            'parent_id' => $request->integer('parent_id') ?: null,
            'max_accounts' => $request->filled('max_accounts') ? max(0, $request->integer('max_accounts')) : null,
            'suspended_at' => $suspend ? ($user->suspended_at ?? now()) : null,
            ...$this->limitAttributes($request),
        ];

        if ($request->filled('server_id')) {
            $attributes['server_id'] = $request->integer('server_id');
        }

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->input('password');
        }

        $user->update($attributes);

        ActivityLog::record(
            $suspend ? 'user.suspended' : 'user.updated',
            $user->email.' was updated by '.$actor->email.'.',
            $user,
            ['role' => $role->value, 'suspended' => $suspend],
            $actor->email,
            $actor->id,
        );

        return to_route('admin.users.index')
            ->with('success', 'Account '.$user->email.' was saved.');
    }

    public function status(Request $request, User $user): RedirectResponse
    {
        $actor = $this->currentUser($request);
        $suspend = ! $user->isSuspended();

        if ($actor->is($user) && $suspend) {
            return back()->with('error', 'You cannot suspend your own account.');
        }

        if ($suspend && $this->isLastAdmin($user)) {
            return back()->with('error', 'This is the last administrator and cannot be suspended.');
        }

        $user->forceFill(['suspended_at' => $suspend ? now() : null])->save();

        ActivityLog::record(
            $suspend ? 'user.suspended' : 'user.activated',
            $user->email.' was '.($suspend ? 'suspended' : 'reactivated').' by '.$actor->email.'.',
            $user,
            [],
            $actor->email,
            $actor->id,
        );

        return to_route('admin.users.index')->with(
            'success',
            $suspend ? $user->email.' is suspended.' : $user->email.' is active again.',
        );
    }

    public function password(Request $request, User $user): RedirectResponse
    {
        $actor = $this->currentUser($request);
        $password = Str::password(16, symbols: true);

        $user->forceFill(['password' => $password])->save();

        ActivityLog::record(
            'user.password',
            $actor->email.' reset the password of '.$user->email.'.',
            $user,
            [],
            $actor->email,
            $actor->id,
        );

        return to_route('admin.users.index')
            ->with('success', 'New password for '.$user->email.'.')
            ->with('secret', $password);
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        $actor = $this->currentUser($request);

        if ($actor->is($user)) {
            return back()->with('error', 'You cannot delete your own account.');
        }

        if ($this->isLastAdmin($user)) {
            return back()->with('error', 'This is the last administrator. Give another account admin rights first.');
        }

        $used = $user->websites()->count()
            + $user->databases()->count()
            + $user->mailAccounts()->count()
            + $user->ftpAccounts()->count();

        if ($used > 0) {
            return back()->with(
                'error',
                $user->email.' still owns '.$used.' item(s). Move or delete them first, or suspend the account.',
            );
        }

        $email = $user->email;
        $user->delete();

        ActivityLog::record(
            'user.deleted',
            $email.' was deleted by '.$actor->email.'.',
            null,
            ['email' => $email],
            $actor->email,
            $actor->id,
        );

        return to_route('admin.users.index')->with('success', 'Account '.$email.' was deleted.');
    }

    /**
     * @return array{q: string, role: string, status: string, sort: string, direction: string}
     */
    private function filters(Request $request): array
    {
        $sort = (string) $request->string('sort');
        $allowed = ['name', 'email', 'created_at', 'last_login_at', 'websites_count'];

        return [
            'q' => trim((string) $request->string('q')),
            'role' => in_array($request->string('role')->toString(), ['admin', 'reseller', 'user'], true)
                ? $request->string('role')->toString()
                : '',
            'status' => in_array($request->string('status')->toString(), ['active', 'suspended'], true)
                ? $request->string('status')->toString()
                : '',
            'sort' => in_array($sort, $allowed, true) ? $sort : 'name',
            'direction' => $request->string('direction')->toString() === 'desc' ? 'desc' : 'asc',
        ];
    }

    /**
     * @param  array{q: string, role: string, status: string, sort: string, direction: string}  $filters
     * @return Builder<User>
     */
    private function query(array $filters): Builder
    {
        return User::query()
            ->when($filters['q'] !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('name', 'like', '%'.$filters['q'].'%')
                    ->orWhere('email', 'like', '%'.$filters['q'].'%'),
            ))
            ->when($filters['role'] !== '', fn (Builder $query) => $query->where('role', $filters['role']))
            ->when(
                $filters['status'] === 'active',
                fn (Builder $query) => $query->whereNull('suspended_at'),
            )
            ->when(
                $filters['status'] === 'suspended',
                fn (Builder $query) => $query->whereNotNull('suspended_at'),
            )
            ->orderBy($filters['sort'], $filters['direction']);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'username' => $user->username,
            'homeDirectory' => $user->isHostingAccount() ? $user->homePath() : null,
            'role' => $user->role->value,
            'roleLabel' => $user->role->label(),
            'parentId' => $user->parent_id,
            'parentName' => $user->parent?->name,
            'serverName' => $user->server?->name,
            'maxAccounts' => $user->max_accounts,
            'clientCount' => (int) $user->getAttribute('clients_count'),
            'suspended' => $user->isSuspended(),
            'lastLogin' => $user->last_login_at?->diffForHumans(),
            'createdAt' => $user->created_at?->format('M j, Y'),
            'planId' => $user->plan_id,
            'planName' => $user->planName(),
            'counts' => [
                'websites' => (int) $user->getAttribute('websites_count'),
                'databases' => (int) $user->getAttribute('databases_count'),
                'mailboxes' => (int) $user->getAttribute('mail_accounts_count'),
                'ftpAccounts' => (int) $user->getAttribute('ftp_accounts_count'),
            ],
            'limits' => [
                'websites' => $this->limits->limit($user, 'websites'),
                'databases' => $this->limits->limit($user, 'databases'),
                'mailboxes' => $this->limits->limit($user, 'mailboxes'),
                'ftp_accounts' => $this->limits->limit($user, 'ftp_accounts'),
                'disk_mb' => $this->limits->limit($user, 'disk_mb'),
                'bandwidth_mb' => $this->limits->limit($user, 'bandwidth_mb'),
                'inodes' => $this->limits->limit($user, 'inodes'),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function activityFor(User $user): array
    {
        return ActivityLog::query()
            ->where(fn (Builder $query) => $query
                ->where('actor_id', $user->id)
                ->orWhere(fn (Builder $inner) => $inner
                    ->where('subject_type', $user->getMorphClass())
                    ->where('subject_id', $user->getKey())))
            ->latest('id')
            ->take(15)
            ->get()
            ->map(fn (ActivityLog $entry): array => [
                'id' => $entry->id,
                'actor' => $entry->actor,
                'action' => $entry->action,
                'description' => $entry->description,
                'createdAt' => $entry->created_at?->format('M j, Y H:i'),
                'timeAgo' => $entry->created_at?->diffForHumans(),
            ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function loginsFor(User $user): array
    {
        return $user->loginEvents()
            ->latest('id')
            ->take(10)
            ->get()
            ->map(fn (LoginEvent $event): array => [
                'id' => $event->id,
                'browser' => $event->browser(),
                'ip' => $event->ip_address,
                'successful' => $event->successful,
                'at' => $event->created_at?->format('M j, Y H:i'),
                'timeAgo' => $event->created_at?->diffForHumans(),
            ])->values()->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sessionsFor(User $user): array
    {
        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($session): array => [
                'id' => (string) $session->id,
                'ip' => $session->ip_address,
                'browser' => LoginEvent::describe($session->user_agent),
                'lastSeen' => Carbon::createFromTimestamp((int) $session->last_activity)->diffForHumans(),
            ])->values()->all();
    }

    private function clearSessions(User $user): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::table('sessions')->where('user_id', $user->id)->delete();
    }

    /**
     * A limit field the form did not send is left alone, so saving one page
     * does not clear a limit that another page set.
     *
     * @return array<string, int|null>
     */
    private function limitAttributes(UserRequest $request): array
    {
        $attributes = [];

        foreach (AccountLimits::COLUMNS as $key => $column) {
            if (! $request->has('limits.'.$key)) {
                continue;
            }

            $value = $request->input('limits.'.$key);
            $attributes[$column] = $value === null || $value === '' ? null : max(0, (int) $value);
        }

        return $attributes;
    }

    private function isLastAdmin(User $user): bool
    {
        if (! $user->isAdmin()) {
            return false;
        }

        return User::query()
            ->where('role', UserRole::Admin->value)
            ->whereKeyNot($user->getKey())
            ->doesntExist();
    }
}
