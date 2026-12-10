<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use App\Services\StackManager;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => fn (): ?array => $request->user()?->only(['id', 'name', 'email', 'role']),
            ],
            'impersonating' => function () use ($request): ?string {
                $id = $request->session()->get('impersonator_id');

                if (! is_int($id) && ! is_string($id)) {
                    return null;
                }

                return User::query()->whereKey($id)->value('name');
            },
            'flash' => [
                'success' => fn (): ?string => $request->session()->get('success'),
                'error' => fn (): ?string => $request->session()->get('error'),
                'info' => fn (): ?string => $request->session()->get('info'),
                'secret' => fn (): ?string => $request->session()->get('secret'),
                'dryRun' => fn (): array => (array) $request->session()->get('dryRun', []),
            ],
            'alertCount' => fn (): int => $request->user() instanceof User
                ? Alert::query()
                    ->where('user_id', $request->user()->id)
                    ->whereNull('read_at')
                    ->count()
                : 0,
            'panel' => [
                'version' => config('panel.version'),
                'host' => gethostname() ?: 'localhost',
            ],
            'hostApply' => function () use ($request): array {
                $last = HostTask::query()->max('ran_at');
                $user = $request->user();
                $pending = HostTask::query()->where('status', 'pending');

                if ($user instanceof User && ! $user->isAdmin()) {
                    $pending->where(fn ($query) => $query
                        ->where('user_id', $user->id)
                        ->orWhereHas('website', fn ($site) => $site->where('user_id', $user->id)));
                }

                return [
                    'enabled' => (bool) config('panel.installer.apply_to_host'),
                    'lastRunAt' => is_string($last) ? Carbon::parse($last)->diffForHumans() : null,
                    'stale' => ! is_string($last) || Carbon::parse($last)->lt(now()->subDay()),
                    'pending' => $pending->count(),
                ];
            },
            'stack' => fn (): array => app(StackManager::class)->payload(),
            'branding' => fn (): array => $this->brandingFor($request),
            'domains' => function () use ($request): array {
                $user = $request->user();

                if (! $user instanceof User) {
                    return [];
                }

                return Website::query()
                    ->visibleTo($user)
                    ->orderBy('domain')
                    ->get(['id', 'domain'])
                    ->map(fn (Website $website): array => [
                        'id' => $website->id,
                        'domain' => $website->domain,
                    ])
                    ->all();
            },
        ];
    }

    /**
     * A reseller may point its own domain at the panel and sign its clients in
     * under its own name. Everyone else sees the normal panel name.
     *
     * @return array{company: string, support_email: string|null, brand_color: string, panel_domain: string|null}
     */
    private function brandingFor(Request $request): array
    {
        $reseller = User::query()
            ->where('panel_domain', strtolower($request->getHost()))
            ->where('role', UserRole::Reseller->value)
            ->first();

        return $reseller?->branding() ?? [
            'company' => (string) config('app.name', 'FreeNetly'),
            'support_email' => null,
            'brand_color' => '#0f766e',
            'panel_domain' => null,
        ];
    }
}
