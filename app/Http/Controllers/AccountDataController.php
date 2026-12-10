<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\User;
use App\Services\AccountPrivacy;
use App\Services\BandwidthGuard;
use App\Services\CpanelArchive;
use App\Services\PlanChange;
use App\Services\SecurityRules;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Account-level data work: traffic, plan change, data copy, erase and the
 * fail2ban settings. No page needs a new Vue file; each answer is a small
 * JSON body or a redirect with a message.
 */
class AccountDataController extends Controller
{
    public function __construct(
        private readonly BandwidthGuard $bandwidth,
        private readonly PlanChange $plans,
        private readonly AccountPrivacy $privacy,
        private readonly SecurityRules $security,
        private readonly CpanelArchive $cpanel,
    ) {}

    public function bandwidth(Request $request): JsonResponse
    {
        $user = $this->actor($request);

        return response()->json([
            'state' => $this->bandwidth->state($user),
            'series' => $this->bandwidth->series($user),
        ]);
    }

    public function changePlan(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);

        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $target = $actor;

        if ($actor->isAdmin() && filled($data['user_id'] ?? null)) {
            $target = User::query()->findOrFail((int) $data['user_id']);
        }

        try {
            $result = $this->plans->change($actor, $target, Plan::query()->findOrFail((int) $data['plan_id']));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $message = 'The plan of '.$target->email.' is now '.$result['user']->plan?->name.'.';

        if ($result['amount_cents'] > 0) {
            $message .= ' Invoice '.$result['invoice']?->number.' is open for '.number_format($result['amount_cents'] / 100, 2).'.';
        }

        if ($result['over'] !== []) {
            $message .= ' The account is over its new limit for: '.implode(', ', $result['over']).'.';
        }

        return back()->with('success', $message);
    }

    public function export(Request $request): JsonResponse|RedirectResponse
    {
        $result = $this->privacy->export($this->actor($request));
        $link = URL::temporarySignedRoute('account.export.download', now()->addHour(), ['file' => basename($result['path'])]);
        $message = 'The copy is ready: '.$link.' ('.$result['bytes'].' bytes).';

        if ($request->expectsJson()) {
            return response()->json(['file' => basename($result['path']), 'bytes' => $result['bytes'], 'url' => $link]);
        }

        return back()->with('success', $message);
    }

    public function download(Request $request, string $file): BinaryFileResponse
    {
        $path = $this->privacy->exportPath($this->actor($request), $file);

        return response()->download($path);
    }

    public function fail2ban(Request $request): RedirectResponse
    {
        $actor = $this->actor($request);

        $data = $request->validate([
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'maxretry' => ['nullable', 'integer', 'between:1,50'],
            'bantime' => ['nullable', 'integer', 'between:60,604800'],
            'findtime' => ['nullable', 'integer', 'between:60,86400'],
        ]);

        $target = $actor;

        if ($actor->isAdmin() && filled($data['user_id'] ?? null)) {
            $target = User::query()->findOrFail((int) $data['user_id']);
        }

        $task = $this->security->fail2ban($actor, $target, $data);

        return back()->with('success', 'The fail2ban jail is host task #'.$task->id.'.');
    }

    public function inspectArchive(Request $request): JsonResponse
    {
        $request->validate([
            'archive' => ['required', 'file', 'max:204800'],
        ]);

        $file = $request->file('archive');
        $path = $file?->getRealPath();

        if (! is_string($path)) {
            return response()->json(['available' => false, 'message' => 'The upload did not arrive.']);
        }

        return response()->json($this->cpanel->inspect($path));
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
