<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Plan;
use App\Services\AccountLimits;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * A reseller makes the plans it sells. A plan can never give a client more
 * than the reseller has.
 */
class PlanController extends Controller
{
    public function __construct(private readonly AccountLimits $limits) {}

    public function index(Request $request): Response
    {
        $reseller = $this->currentUser($request);

        return Inertia::render('reseller/Plans', [
            'plans' => Plan::query()
                ->where('owner_id', $reseller->id)
                ->withCount('users')
                ->orderBy('name')
                ->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->id,
                    'name' => $plan->name,
                    'limits' => $this->limits->planDefaults($plan),
                    'users' => (int) $plan->getAttribute('users_count'),
                ])->values(),
            'defaults' => collect(AccountLimits::KEYS)->mapWithKeys(
                fn (string $key): array => [$key => $this->limits->limit($reseller, $key)],
            )->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $plan = Plan::query()->create($this->attributes($request));
        $this->log($request, 'plan.created', $plan->name.' was created as your plan.');

        return back()->with('success', 'Plan '.$plan->name.' was created.');
    }

    public function update(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless($plan->owner_id === $this->currentUser($request)->id, 404);

        $plan->update($this->attributes($request));
        $this->log($request, 'plan.updated', $plan->name.' was saved.');

        return back()->with('success', 'Plan '.$plan->name.' was saved.');
    }

    public function destroy(Request $request, Plan $plan): RedirectResponse
    {
        abort_unless($plan->owner_id === $this->currentUser($request)->id, 404);

        if ($plan->users()->exists()) {
            return back()->with('error', $plan->name.' is still assigned to a client.');
        }

        $name = $plan->name;
        $plan->delete();

        return back()->with('success', 'Plan '.$name.' was deleted.');
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request): array
    {
        $reseller = $this->currentUser($request);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:200'],
            'limits' => ['array'],
            'limits.websites' => ['nullable', 'integer', 'min:0'],
            'limits.databases' => ['nullable', 'integer', 'min:0'],
            'limits.mailboxes' => ['nullable', 'integer', 'min:0'],
            'limits.ftp_accounts' => ['nullable', 'integer', 'min:0'],
            'limits.disk_mb' => ['nullable', 'integer', 'min:0'],
            'limits.bandwidth_mb' => ['nullable', 'integer', 'min:0'],
            'limits.inodes' => ['nullable', 'integer', 'min:0'],
        ]);

        $attributes = [
            'name' => (string) $data['name'],
            'notes' => $data['notes'] ?? null,
            'owner_id' => $reseller->id,
        ];

        foreach (AccountLimits::COLUMNS as $key => $column) {
            $value = $data['limits'][$key] ?? null;

            if ($value === null || $value === '') {
                $attributes[$column] = null;

                continue;
            }

            $ceiling = $this->limits->limit($reseller, $key);

            if ((int) $value > $ceiling) {
                throw ValidationException::withMessages([
                    'limits.'.$key => 'You cannot give a client more '.$key.' than you have ('.$ceiling.').',
                ]);
            }

            $attributes[$column] = (int) $value;
        }

        return $attributes;
    }

    private function log(Request $request, string $action, string $description): void
    {
        $actor = $this->currentUser($request);

        ActivityLog::record($action, $description, null, [], $actor->email, $actor->id);
    }
}
