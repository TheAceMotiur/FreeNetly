<?php

namespace App\Http\Controllers;

use App\Models\MailAccount;
use App\Models\MailMigration;
use App\Models\MailQuarantine;
use App\Models\User;
use App\Services\Antivirus;
use App\Services\Auditor;
use App\Services\MailMigrator;
use App\Services\SpamQuarantine;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Copy mail from an old provider, look at the quarantine and scan a mailbox.
 */
class MailParityController extends Controller
{
    public function __construct(
        private readonly MailMigrator $migrator,
        private readonly SpamQuarantine $quarantine,
        private readonly Antivirus $antivirus,
        private readonly Auditor $audit,
    ) {}

    /**
     * The screen that lists the held messages of every mailbox the account can
     * see, plus the copies that were asked for.
     */
    public function page(Request $request): Response
    {
        $user = $this->actor($request);
        $accounts = MailAccount::query()->visibleTo($user)->orderBy('email')->get();

        return Inertia::render('mail/Quarantine', [
            'accounts' => $accounts->map(fn (MailAccount $account): array => [
                'id' => $account->id,
                'email' => $account->email,
                'spamFilter' => (bool) $account->spam_filter,
                'spamScore' => $this->quarantine->threshold($account),
                'held' => $this->quarantine->payload($account),
            ])->values(),
            'migrations' => $this->migrator->payload($user),
        ]);
    }

    public function migrations(Request $request): JsonResponse
    {
        return response()->json(['migrations' => $this->migrator->payload($this->actor($request))]);
    }

    public function migrate(Request $request, MailAccount $mailAccount): RedirectResponse
    {
        $this->guard($request, $mailAccount);

        if ($request->boolean('dry_run')) {
            return back()
                ->with('info', 'Nothing was copied. This step would run with both passwords hidden.')
                ->with('dryRun', $this->migrator->preview($mailAccount, $request->all()));
        }

        $data = $request->validate([
            'source_host' => ['required', 'string', 'max:190'],
            'source_port' => ['nullable', 'integer'],
            'source_user' => ['required', 'email', 'max:190'],
            'source_password' => ['required', 'string', 'max:200'],
        ]);

        try {
            $result = $this->migrator->start($this->actor($request), $mailAccount, $data);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->audit->record($this->actor($request), 'mail.migrated', $mailAccount, ['from' => $data['source_user'], 'task' => $result['task']->id]);

        return back()->with('success', 'The copy is host task #'.$result['task']->id.'. Old mail stays untouched.');
    }

    public function quarantine(Request $request, MailAccount $mailAccount): JsonResponse
    {
        $this->guard($request, $mailAccount);

        return response()->json([
            'threshold' => $this->quarantine->threshold($mailAccount),
            'messages' => $this->quarantine->payload($mailAccount),
        ]);
    }

    public function release(Request $request, MailQuarantine $quarantine): RedirectResponse
    {
        try {
            $task = $this->quarantine->release($quarantine, $this->actor($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->audit->record($this->actor($request), 'mail.quarantine_released', $quarantine, ['task' => $task->id]);

        return back()->with('success', 'The message was released as host task #'.$task->id.'.');
    }

    public function discard(Request $request, MailQuarantine $quarantine): RedirectResponse
    {
        try {
            $task = $this->quarantine->discard($quarantine, $this->actor($request));
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->audit->record($this->actor($request), 'mail.quarantine_discarded', $quarantine, ['task' => $task->id]);

        return back()->with('success', 'The message was removed as host task #'.$task->id.'.');
    }

    public function spamScore(Request $request, MailAccount $mailAccount): RedirectResponse
    {
        $this->guard($request, $mailAccount);

        $data = $request->validate(['score' => ['required', 'integer', 'between:1,20']]);

        $this->quarantine->setThreshold($mailAccount, $this->actor($request), (int) $data['score']);

        $this->audit->record($this->actor($request), 'mail.spam_score', $mailAccount, ['score' => (int) $data['score']]);

        return back()->with('success', 'The spam score of '.$mailAccount->email.' is '.$data['score'].'.');
    }

    public function antivirus(Request $request, MailAccount $mailAccount): JsonResponse|RedirectResponse
    {
        $this->guard($request, $mailAccount);

        $result = $this->antivirus->scanMailbox($mailAccount, $this->actor($request));
        $this->audit->record($this->actor($request), 'mail.antivirus', $mailAccount, ['task' => $result['task']->id]);

        if ($request->expectsJson()) {
            return response()->json(['scan' => $result['scan']->id, 'task' => $result['task']->id]);
        }

        return back()->with('success', 'The virus scan is host task #'.$result['task']->id.'.');
    }

    public function report(Request $request, MailMigration $migration): RedirectResponse
    {
        $this->guardMigration($request, $migration);

        $data = $request->validate([
            'messages' => ['required', 'integer', 'min:0'],
            'expected' => ['nullable', 'integer', 'min:0'],
            'log' => ['nullable', 'string', 'max:20000'],
            'failed' => ['boolean'],
        ]);

        if ((bool) ($data['failed'] ?? false)) {
            $this->migrator->fail($migration, (string) ($data['log'] ?? 'The copy failed.'));
        } else {
            $this->migrator->record(
                $migration,
                (int) $data['messages'],
                $data['log'] ?? null,
                isset($data['expected']) ? (int) $data['expected'] : null,
            );
        }

        $this->audit->record($this->actor($request), 'mail.migration_result', $migration, ['messages' => (int) $data['messages']]);

        return back()->with('success', 'The migration result was stored.');
    }

    /**
     * Copy the rest of a mailbox that stopped early.
     */
    public function resume(Request $request, MailMigration $migration): RedirectResponse
    {
        try {
            $result = $this->migrator->resume($this->actor($request), $migration);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->audit->record($this->actor($request), 'mail.migration_resumed', $migration, ['task' => $result['task']->id]);

        return back()->with('success', 'The copy continues as host task #'.$result['task']->id.'.');
    }

    /**
     * Compare the copied count with the count of the old mailbox.
     */
    public function verify(Request $request, MailMigration $migration): RedirectResponse
    {
        try {
            $result = $this->migrator->verify($this->actor($request), $migration);
        } catch (ValidationException $exception) {
            return back()->with('error', $exception->validator->errors()->first());
        }

        $this->audit->record($this->actor($request), 'mail.migration_verified', $migration, $result);

        return back()->with(
            $result['ok'] ? 'success' : 'error',
            $result['ok']
                ? 'Every message of the old mailbox is in the new one ('.$result['messages'].' of '.$result['expected'].').'
                : 'The new mailbox holds '.$result['messages'].' of '.$result['expected'].' message(s). Run the copy again.',
        );
    }

    private function guard(Request $request, MailAccount $mailAccount): void
    {
        $user = $this->actor($request);

        abort_unless($user->isAdmin() || (int) $mailAccount->user_id === $user->id, 403);
    }

    private function guardMigration(Request $request, MailMigration $migration): void
    {
        $user = $this->actor($request);

        abort_unless($user->isAdmin() || (int) $migration->user_id === $user->id, 403);
    }

    private function actor(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
