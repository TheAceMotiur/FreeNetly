<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\AccountTransfer;
use App\Models\Server;
use App\Models\User;
use App\Services\AccountPrivacy;
use App\Services\AccountTransferService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Move an account to another server, and the full erase of one account.
 */
class TransferController extends Controller
{
    public function __construct(
        private readonly AccountTransferService $transfers,
        private readonly AccountPrivacy $privacy,
    ) {}

    public function index(Request $request): JsonResponse|Response
    {
        /** @var User $user */
        $user = $request->user();
        $rows = $this->transfers->payload($user);

        if ($request->expectsJson()) {
            return response()->json(['transfers' => $rows]);
        }

        return Inertia::render('admin/Transfers', [
            'transfers' => $rows,
            'accounts' => User::query()
                ->where('role', '!=', UserRole::Admin->value)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'server_id'])
                ->map(fn (User $account): array => [
                    'id' => $account->id,
                    'label' => $account->name.' ('.$account->email.')',
                ])->values(),
            'servers' => Server::query()
                ->orderBy('name')
                ->get(['id', 'name', 'hostname'])
                ->map(fn (Server $server): array => [
                    'id' => $server->id,
                    'name' => $server->name,
                    'hostname' => $server->hostname,
                ])->values(),
            'parts' => AccountTransferService::PARTS,
        ]);
    }

    public function store(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'server_id' => ['required', 'integer', 'exists:servers,id'],
            'parts' => ['nullable', 'array'],
            'parts.*' => ['string', 'in:files,database,mail,dns,ssl'],
            'mode' => ['nullable', 'string', 'in:live,offline'],
        ]);

        $target = Server::query()->findOrFail((int) $data['server_id']);

        if ($request->boolean('dry_run')) {
            if (! $this->actor($request)->isAdmin()) {
                return back()->with('error', 'Only an administrator can plan a move.');
            }

            $preview = $this->transfers->preview($user, $target, (array) ($data['parts'] ?? []), (string) ($data['mode'] ?? 'live'));

            return back()
                ->with('info', 'Nothing was changed. '.count($preview['lines']).' step(s) would run for '.$user->email.'.')
                ->with('dryRun', $preview['lines']);
        }

        try {
            $result = $this->transfers->start(
                $this->actor($request),
                $user,
                $target,
                (array) ($data['parts'] ?? []),
                (string) ($data['mode'] ?? 'live'),
            );
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The move is host task #'.$result['task']->id.' to '.$result['transfer']->target?->hostname.'.');
    }

    public function complete(Request $request, AccountTransfer $transfer): RedirectResponse
    {
        try {
            $this->transfers->complete($transfer, $this->actor($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The move of '.$transfer->user?->email.' is complete.');
    }

    public function verify(Request $request, AccountTransfer $transfer): RedirectResponse
    {
        try {
            $result = $this->transfers->verify($transfer, $this->actor($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? 'Every part of the move is present on the account.'
                : 'Some parts of the move are missing. Read the check before you finish the move.',
        );
    }

    public function cancel(Request $request, AccountTransfer $transfer): RedirectResponse
    {
        try {
            $this->transfers->cancel($transfer, $this->actor($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The move was cancelled. Nothing was removed.');
    }

    public function erase(Request $request, User $user): RedirectResponse
    {
        try {
            $result = $this->privacy->erase($this->actor($request), $user);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        return back()->with('success', 'The account and its data were erased. '.$result['queued'].' host cleanup task(s) were queued.');
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
