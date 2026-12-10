<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlanRequest;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Services\AccountLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class PlanController extends Controller
{
    public function __construct(private readonly AccountLimits $limits) {}

    public function index(Request $request): Response
    {
        $defaults = [];

        foreach (AccountLimits::KEYS as $key) {
            $configKey = $key === 'mailboxes' ? 'emails' : $key;
            $defaults[$key] = (int) config('panel.limits.'.$configKey);
        }

        return Inertia::render('admin/Plans', [
            'plans' => Plan::query()
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'notes' => $plan->notes,
                    'limits' => $this->limits->planDefaults($plan),
                    'isReseller' => $plan->isResellerPlan(),
                    'maxAccounts' => $plan->max_accounts,
                    'priceCents' => (int) $plan->price_cents,
                    'dnsTemplate' => $this->templateText($plan),
                    'users' => (int) $plan->getAttribute('users_count'),
                ])->values(),
            'defaults' => $defaults,
            'summary' => [
                'plans' => Plan::query()->count(),
                'assigned' => User::query()->whereNotNull('plan_id')->count(),
                'accounts' => User::query()->count(),
            ],
            'selfId' => $this->currentUser($request)->id,
        ]);
    }

    public function store(PlanRequest $request): RedirectResponse
    {
        $plan = Plan::query()->create($this->attributes($request));
        $this->log($request, 'plan.created', $plan->name.' was created as a plan.');

        return to_route('admin.plans.index')->with('success', 'Plan '.$plan->name.' was created.');
    }

    public function update(PlanRequest $request, Plan $plan): RedirectResponse
    {
        $plan->update($this->attributes($request));
        $this->log($request, 'plan.updated', $plan->name.' was changed.');

        return to_route('admin.plans.index')->with('success', 'Plan '.$plan->name.' was saved.');
    }

    public function destroy(Request $request, Plan $plan): RedirectResponse
    {
        $users = $plan->users()->count();

        if ($users > 0) {
            return back()->with(
                'error',
                $plan->name.' is used by '.$users.' account(s). Move them to another plan first.',
            );
        }

        $name = $plan->name;
        $plan->delete();

        $this->log($request, 'plan.deleted', $name.' was deleted.');

        return to_route('admin.plans.index')->with('success', 'Plan '.$name.' was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(PlanRequest $request): array
    {
        return [
            'name' => (string) $request->string('name'),
            'notes' => $request->filled('notes') ? (string) $request->string('notes') : null,
            'max_websites' => $this->value($request, 'websites'),
            'max_databases' => $this->value($request, 'databases'),
            'max_mailboxes' => $this->value($request, 'mailboxes'),
            'max_ftp_accounts' => $this->value($request, 'ftp_accounts'),
            'max_disk_mb' => $this->value($request, 'disk_mb'),
            'max_bandwidth_mb' => $this->value($request, 'bandwidth_mb'),
            'max_inodes' => $this->value($request, 'inodes'),
            'price_cents' => $this->price($request),
            'dns_template' => $this->template($request),
            'is_reseller' => $request->boolean('is_reseller'),
            'max_accounts' => $this->value($request, 'max_accounts'),
        ];
    }

    private function price(PlanRequest $request): int
    {
        return max(0, (int) $request->input('price_cents', 0));
    }

    /**
     * One record per line: name, type, value, and the priority for MX.
     *
     * @return array<int, array<string, mixed>>|null
     */
    private function template(PlanRequest $request): ?array
    {
        $text = trim((string) $request->input('dns_template', ''));

        if ($text === '') {
            return null;
        }

        $rows = [];

        foreach (preg_split('/\R/', $text) ?: [] as $line) {
            $line = trim($line);

            if ($line === '' || str_starts_with($line, ';') || str_starts_with($line, '#')) {
                continue;
            }

            $parts = preg_split('/\s+/', $line) ?: [];

            if (count($parts) < 3) {
                throw ValidationException::withMessages([
                    'dns_template' => 'Each DNS line needs a name, a type and a value: www CNAME {{domain}}.',
                ]);
            }

            $type = strtoupper($parts[1]);
            $rows[] = [
                'name' => $parts[0],
                'type' => $type,
                'content' => $parts[2],
                'priority' => $type === 'MX' && isset($parts[3]) ? max(0, (int) $parts[3]) : null,
            ];

            if (count($rows) >= 50) {
                break;
            }
        }

        return $rows === [] ? null : $rows;
    }

    private function templateText(Plan $plan): string
    {
        return implode("\n", array_map(static function (array $row): string {
            $line = ($row['name'] ?? '@').' '.($row['type'] ?? 'A').' '.($row['content'] ?? '');

            return ($row['type'] ?? '') === 'MX' && isset($row['priority']) ? $line.' '.$row['priority'] : $line;
        }, $plan->dnsTemplate()));
    }

    private function value(PlanRequest $request, string $key): ?int
    {
        $value = $request->input('limits.'.$key);

        return $value === null || $value === '' ? null : max(0, (int) $value);
    }

    private function log(Request $request, string $action, string $description): void
    {
        $actor = $this->currentUser($request);

        ActivityLog::record($action, $description, null, [], $actor->email, $actor->id);
    }
}
