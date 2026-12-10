<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteRedirect;
use App\Services\Antivirus;
use App\Services\Auditor;
use App\Services\DnsPropagation;
use App\Services\DnsZoneService;
use App\Services\EnvironmentFile;
use App\Services\ErrorPageManager;
use App\Services\HostExecutor;
use App\Services\Maintenance;
use App\Services\PhpExtensions;
use App\Services\RedirectManager;
use App\Services\SecurityRules;
use App\Services\SiteLimits;
use App\Services\SitePublisher;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The small per-site settings of the parity batch: redirects, error pages,
 * PHP extensions, the environment file, admin access rules and the checks for
 * DNS and viruses.
 */
class WebsiteParityController extends Controller
{
    public function __construct(
        private readonly RedirectManager $redirects,
        private readonly ErrorPageManager $errors,
        private readonly PhpExtensions $extensions,
        private readonly EnvironmentFile $environment,
        private readonly SecurityRules $security,
        private readonly DnsPropagation $propagation,
        private readonly Antivirus $antivirus,
        private readonly DnsZoneService $zones,
        private readonly SitePublisher $publisher,
        private readonly HostExecutor $host,
        private readonly SiteLimits $siteLimits,
        private readonly Auditor $audit,
        private readonly Maintenance $maintenance,
    ) {}

    public function show(Request $request, Website $website): JsonResponse
    {
        return response()->json($this->payload($request, $website));
    }

    /**
     * The same data as a page, with a button for the host steps.
     */
    public function page(Request $request, Website $website): Response
    {
        return Inertia::render('websites/Parity', $this->payload($request, $website) + [
            'antivirus' => $this->antivirus->payload($this->actor($request)),
            'canManageHost' => $this->host->canManageHost(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(Request $request, Website $website): array
    {
        $this->guard($request, $website);

        return [
            'website' => [
                'id' => $website->id,
                'domain' => $website->domain,
                'engine' => $website->engine->label(),
                'phpVersion' => $website->php_version,
            ],
            'redirects' => $this->redirects->payload($website),
            'errorPages' => $this->errors->payload($website),
            'phpExtensions' => $this->extensions->current($website),
            'phpCatalog' => $this->extensions->catalog(),
            'environment' => $this->environment->payload($website),
            'adminAllowIps' => $website->admin_allow_ips ?? [],
            'modsecurity' => (bool) $website->modsecurity,
            'throttleKbps' => $website->throttle_kbps,
            'maintenance' => [
                'on' => $website->maintenance_at !== null,
                'note' => $website->maintenance_note,
                'ips' => $website->maintenance_ips ?? [],
                'supported' => $this->maintenance->supports($website),
            ],
            'resourceLimits' => $website->user instanceof User
                ? $this->siteLimits->payload($website->user)
                : ['cpu_percent' => 0, 'memory_mb' => 0, 'processes' => 0, 'slice' => '', 'path' => '', 'exists' => false],
        ];
    }

    /**
     * Write the web server files of this one site, test them and reload.
     */
    public function applyHost(Request $request, Website $website): RedirectResponse|JsonResponse
    {
        $this->guard($request, $website);

        $result = $this->publisher->apply($website, $this->actor($request));
        $this->record($request, 'website.published', $website, ['status' => $result['status']]);

        if ($request->expectsJson()) {
            return response()->json($result);
        }

        return back()->with(
            in_array($result['status'], ['failed', 'rolled_back'], true) ? 'error' : 'success',
            $website->domain.': '.$result['detail'],
        );
    }

    public function redirectStore(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'from_path' => ['required', 'string', 'max:190'],
            'to_url' => ['required', 'string', 'max:500'],
            'status_code' => ['nullable', 'integer'],
        ]);

        try {
            $this->redirects->add($website, $this->actor($request), $data);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.redirect_added', $website);

        return back()->with('success', 'The redirect was added. Publish the site to apply it.');
    }

    public function redirectDestroy(Request $request, Website $website, WebsiteRedirect $redirect): RedirectResponse
    {
        $this->guard($request, $website);

        $this->redirects->remove($website, $this->actor($request), $redirect->id);
        $this->record($request, 'website.redirect_removed', $website);

        return back()->with('success', 'The redirect was removed.');
    }

    public function errorPageStore(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'status_code' => ['required', 'integer'],
            'body' => ['required', 'string', 'max:200000'],
        ]);

        try {
            $this->errors->set($website, $this->actor($request), (int) $data['status_code'], (string) $data['body']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.error_page_saved', $website, ['code' => (int) $data['status_code']]);

        return back()->with('success', 'The error page was saved.');
    }

    public function errorPageDestroy(Request $request, Website $website, int $code): RedirectResponse
    {
        $this->guard($request, $website);

        $this->errors->clear($website, $this->actor($request), $code);
        $this->record($request, 'website.error_page_removed', $website, ['code' => $code]);

        return back()->with('success', 'The custom error page was removed.');
    }

    public function phpExtensions(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'extensions' => ['array'],
            'extensions.*' => ['string', 'max:32'],
        ]);

        try {
            $result = $this->extensions->set($website, $this->actor($request), (array) ($data['extensions'] ?? []));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.php_extensions', $website, ['extensions' => (array) ($data['extensions'] ?? [])]);

        return back()->with('success', 'PHP extensions saved as host task #'.$result['task']->id.'.');
    }

    public function env(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'env' => ['required', 'array'],
            'env.*' => ['nullable', 'string', 'max:4000'],
        ]);

        try {
            $task = $this->environment->save($website, $this->actor($request), (array) $data['env']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.env', $website, ['keys' => array_keys((array) $data['env'])]);

        return back()->with('success', 'The .env was saved as host task #'.$task->id.'.');
    }

    public function adminAllowList(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'ips' => ['array'],
            'ips.*' => ['string', 'max:45'],
        ]);

        try {
            $task = $this->security->setAdminAllowList($website, $this->actor($request), (array) ($data['ips'] ?? []));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.admin_allow_list', $website, ['ips' => (array) ($data['ips'] ?? [])]);

        return back()->with('success', 'The wp-admin allow list is host task #'.$task->id.'.');
    }

    public function modSecurity(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate(['enabled' => ['required', 'boolean']]);

        $task = $this->security->setModSecurity($website, $this->actor($request), (bool) $data['enabled']);
        $this->record($request, 'website.modsecurity', $website, ['enabled' => (bool) $data['enabled']]);

        return back()->with('success', 'ModSecurity is host task #'.$task->id.'.');
    }

    public function dnsPropagation(Request $request, Website $website): JsonResponse
    {
        $this->guard($request, $website);

        $zone = $this->zones->ensure($website);

        return response()->json($this->propagation->check($zone));
    }

    public function antivirus(Request $request, Website $website): JsonResponse|RedirectResponse
    {
        $this->guard($request, $website);

        $result = $this->antivirus->scanSite($website, $this->actor($request));
        $this->record($request, 'website.antivirus', $website, ['task' => $result['task']->id]);

        if ($request->expectsJson()) {
            return response()->json([
                'scan' => $result['scan']->id,
                'task' => $result['task']->id,
                'message' => 'The scan is host task #'.$result['task']->id.'.',
            ]);
        }

        return back()->with('success', 'The virus scan is host task #'.$result['task']->id.'.');
    }

    /**
     * Close the site with a 503 page, or open it again. Listed addresses keep
     * their access.
     */
    public function maintenance(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);

        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'note' => ['nullable', 'string', 'max:500'],
            'ips' => ['array'],
            'ips.*' => ['string', 'max:45'],
        ]);

        $on = (bool) $data['enabled'];

        try {
            $task = $this->maintenance->set(
                $website,
                $this->actor($request),
                $on,
                (array) ($data['ips'] ?? []),
                $data['note'] ?? null,
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->record($request, 'website.maintenance', $website, ['on' => $on, 'task' => $task->id]);

        return back()->with(
            'success',
            ($on ? 'Maintenance mode is on' : 'The site is open again').' as host task #'.$task->id.'.',
        );
    }

    /**
     * Set the CPU, memory and process cap of the account on the host.
     */
    public function resourceLimits(Request $request, Website $website): RedirectResponse
    {
        $this->guard($request, $website);
        $owner = $website->user;

        if (! $owner instanceof User) {
            return back()->with('error', 'The site has no account, so its limits cannot be set.');
        }

        $task = $this->siteLimits->apply($owner, $website);
        $this->record($request, 'website.resource_limits', $website, ['task' => $task->id]);

        return back()->with('success', 'The CPU, memory and process limits are host task #'.$task->id.'.');
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function record(Request $request, string $action, Website $website, array $meta = []): void
    {
        $this->audit->record($this->actor($request), $action, $website, $meta);
    }

    private function guard(Request $request, Website $website): void
    {
        abort_unless($website->isVisibleTo($this->actor($request)), 403);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
