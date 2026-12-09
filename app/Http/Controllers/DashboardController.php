<?php

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\ActivityLog;
use App\Models\StackInstall;
use App\Models\User;
use App\Models\Website;
use App\Services\AccountLimits;
use App\Services\ServiceProbe;
use App\Services\StackManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(
        Request $request,
        ServiceProbe $probe,
        StackManager $stacks,
        AccountLimits $limits,
    ): Response {
        $user = $this->currentUser($request);
        $usage = $limits->summary($user);
        $isAdmin = $user->isAdmin();

        $websites = $user->websites()->orderBy('domain');
        $visible = $user->websites();

        if ($isAdmin) {
            $websites = Website::query()->orderBy('domain');
            $visible = Website::query();
        }

        $activeSince = $websites->clone()->min('created_at');

        return Inertia::render('Dashboard', [
            'audience' => $isAdmin ? 'admin' : 'user',
            'stats' => [
                'websites' => $usage['websites']['used'],
                'databases' => $usage['databases']['used'],
                'mailboxes' => $usage['mailboxes']['used'],
                'ftpAccounts' => $usage['ftp_accounts']['used'],
            ],
            'limits' => $usage,
            'usage' => [
                'disk' => $usage['disk_mb'],
                'bandwidth' => $usage['bandwidth_mb'],
                'emails' => $usage['mailboxes'],
                'ftp' => $usage['ftp_accounts'],
                'databases' => $usage['databases'],
                'inodes' => $usage['inodes'],
            ],
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'roleLabel' => $user->role->label(),
                'domain' => $visible->clone()->orderBy('domain')->value('domain'),
                'lastLogin' => $user->last_login_at?->format('n/j/Y, g:i A'),
                'activeSince' => $activeSince ? Carbon::parse($activeSince)->format('n/j/Y, g:i:s A') : null,
            ],
            'domains' => $visible->clone()
                ->orderBy('domain')
                ->get(['id', 'domain'])
                ->map(fn ($website): array => [
                    'id' => $website->id,
                    'domain' => $website->domain,
                ]),
            'recentActivity' => ActivityLog::query()
                ->where('actor_id', $user->id)
                ->latest('id')
                ->take(6)
                ->get()
                ->map(fn (ActivityLog $entry): array => [
                    'id' => $entry->id,
                    'action' => $entry->action,
                    'description' => $entry->description,
                    'timeAgo' => $entry->created_at?->diffForHumans(),
                ])
                ->values(),
            'recentWebsites' => $visible->clone()
                ->latest()
                ->take(5)
                ->get()
                ->map(fn ($website): array => [
                    'id' => $website->id,
                    'domain' => $website->domain,
                    'engine' => $website->engine->value,
                    'engineLabel' => $website->engine->label(),
                    'phpVersion' => $website->php_version,
                    'status' => $website->status->value,
                    'statusLabel' => $website->status->label(),
                    'createdAt' => $website->created_at?->diffForHumans(),
                ])
                ->values(),
            'administration' => $isAdmin ? [
                'users' => User::query()->count(),
                'admins' => User::query()->where('role', UserRole::Admin->value)->count(),
                'suspended' => User::query()->whereNotNull('suspended_at')->count(),
                'installs' => StackInstall::query()->count(),
            ] : null,
            'services' => $probe->summary(),
            'stack' => $stacks->payload(),
            'runtime' => [
                'php' => PHP_VERSION,
                'laravel' => app()->version(),
                'host' => gethostname() ?: 'localhost',
                'os' => PHP_OS_FAMILY,
                'panelVersion' => config('panel.version'),
            ],
        ]);
    }
}
