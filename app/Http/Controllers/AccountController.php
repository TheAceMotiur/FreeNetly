<?php

namespace App\Http\Controllers;

use App\Http\Requests\AccountUpdateRequest;
use App\Models\ActivityLog;
use App\Models\LoginEvent;
use App\Services\AccountLimits;
use App\Services\TwoFactorService;
use App\Services\UsageCollector;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class AccountController extends Controller
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly UsageCollector $usage,
    ) {}

    public function index(Request $request): Response
    {
        $user = $this->currentUser($request);

        return Inertia::render('account/Index', [
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'role' => $user->role->value,
                'roleLabel' => $user->role->label(),
                'lastLogin' => $user->last_login_at?->diffForHumans(),
                'createdAt' => $user->created_at?->format('M j, Y'),
                'planName' => $user->planName(),
            ],
            'limits' => $this->limits->summary($user),
            'logins' => $user->loginEvents()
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
                ])->values(),
            'activity' => ActivityLog::query()
                ->where('actor_id', $user->id)
                ->latest('id')
                ->take(10)
                ->get()
                ->map(fn (ActivityLog $entry): array => [
                    'id' => $entry->id,
                    'action' => $entry->action,
                    'description' => $entry->description,
                    'timeAgo' => $entry->created_at?->diffForHumans(),
                ])->values(),
            'sessions' => $this->sessionsFor($request),
            'twoFactor' => [
                'enabled' => $user->hasTwoFactor(),
                'pending' => $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null,
                'setup' => $request->session()->get('two_factor_setup'),
                'recoveryCount' => count(json_decode((string) $user->two_factor_recovery_codes, true) ?: []),
            ],
            'usageHistory' => $this->usage->history($user),
        ]);
    }

    public function startTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->currentUser($request);
        $setup = $twoFactor->begin($user);

        return back()
            ->with('two_factor_setup', $setup)
            ->with('success', 'Add the secret to your authenticator app, then enter the six-digit code.');
    }

    public function confirmTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->currentUser($request);
        $data = $request->validate(['code' => ['required', 'string', 'max:20']]);

        try {
            $twoFactor->confirm($user, (string) $data['code']);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        ActivityLog::record(
            'account.two_factor',
            $user->email.' turned on two-factor sign-in.',
            $user,
            [],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'Two-factor sign-in is on. Store the recovery codes in a safe place.');
    }

    public function disableTwoFactor(Request $request, TwoFactorService $twoFactor): RedirectResponse
    {
        $user = $this->currentUser($request);
        $request->validate(['password' => ['required', 'current_password']]);

        $twoFactor->disable($user);

        ActivityLog::record(
            'account.two_factor_off',
            $user->email.' turned off two-factor sign-in.',
            $user,
            [],
            $user->email,
            $user->id,
        );

        return back()->with('success', 'Two-factor sign-in is off.');
    }

    public function update(AccountUpdateRequest $request): RedirectResponse
    {
        $user = $this->currentUser($request);
        $attributes = $request->safe()->only(['name', 'email']);

        if ($request->filled('password')) {
            $attributes['password'] = (string) $request->input('password');
        }

        $user->update($attributes);

        ActivityLog::record(
            'account.updated',
            $user->email.' updated the account details.',
            $user,
            [],
            $user->email,
            $user->id,
        );

        return to_route('account.index')->with('success', 'Your account was updated.');
    }

    /**
     * Sign this account out everywhere except the browser that asked.
     */
    public function sessions(Request $request): RedirectResponse
    {
        $user = $this->currentUser($request);

        if (config('session.driver') !== 'database') {
            return back()->with('error', 'The panel does not use database sessions, so other sessions cannot be ended.');
        }

        $closed = DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->delete();

        ActivityLog::record(
            'account.sessions',
            $user->email.' ended '.$closed.' other session(s).',
            $user,
            ['sessions' => $closed],
            $user->email,
            $user->id,
        );

        return back()->with('success', $closed.' other session(s) were ended.');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function sessionsFor(Request $request): array
    {
        $user = $this->currentUser($request);

        if (config('session.driver') !== 'database') {
            return [];
        }

        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('id', '!=', $request->session()->getId())
            ->orderByDesc('last_activity')
            ->get()
            ->map(fn ($session): array => [
                'id' => (string) $session->id,
                'ip' => $session->ip_address,
                'browser' => LoginEvent::describe($session->user_agent),
                'lastSeen' => Carbon::createFromTimestamp((int) $session->last_activity)->diffForHumans(),
            ])->values()->all();
    }
}
