<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\MailMigration;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Copies the mail of an old provider into a mailbox of this panel with
 * imapsync. The copy is a host task, so a failure stays visible.
 */
class MailMigrator
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @param  array{source_host: string, source_port?: int|string|null, source_user: string, source_password: string}  $data
     * @return array{migration: MailMigration, task: HostTask}
     */
    public function start(User $actor, MailAccount $target, array $data): array
    {
        if ((int) $target->user_id !== $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['mailbox' => 'This mailbox is not yours to fill.']);
        }

        $host = trim((string) ($data['source_host'] ?? ''));
        $sourceUser = trim((string) ($data['source_user'] ?? ''));
        $password = (string) ($data['source_password'] ?? '');
        $port = (int) ($data['source_port'] ?? 993);

        if (preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/i', $host) !== 1) {
            throw ValidationException::withMessages(['source_host' => 'Use the mail server name, such as mail.old-host.com.']);
        }

        if (filter_var($sourceUser, FILTER_VALIDATE_EMAIL) === false) {
            throw ValidationException::withMessages(['source_user' => 'Use the full old address, such as name@old-host.com.']);
        }

        if ($password === '' || $port < 1 || $port > 65535) {
            throw ValidationException::withMessages(['source_password' => 'Add the old password and a port between 1 and 65535.']);
        }

        $migration = MailMigration::query()->create([
            'user_id' => $actor->id,
            'mail_account_id' => $target->id,
            'source_host' => $host,
            'source_port' => $port,
            'source_user' => $sourceUser,
            'source_password' => $password,
            'status' => 'queued',
            'started_at' => now(),
        ]);

        $task = $this->tasks->queue(
            $actor,
            'mail',
            'Copy mail from '.$sourceUser.' to '.$target->email,
            $this->command($migration, $target),
        );

        return ['migration' => $migration, 'task' => $task];
    }

    public function record(MailMigration $migration, int $messages, ?string $log = null, ?int $expected = null): MailMigration
    {
        $migration->forceFill([
            'messages' => max(0, $messages),
            'expected_messages' => max(0, (int) ($expected ?? $migration->expected_messages)),
            'log' => $log === null ? null : substr($log, 0, 20000),
            'status' => 'done',
            'finished_at' => now(),
        ])->save();

        return $migration;
    }

    /**
     * Copy the rest with the same settings. A copy that stopped early keeps
     * its old results and its log until the new run writes over them.
     *
     * @return array{migration: MailMigration, task: HostTask}
     */
    public function resume(User $actor, MailMigration $migration): array
    {
        if (! $actor->isAdmin() && (int) $migration->user_id !== $actor->id) {
            throw ValidationException::withMessages(['migration' => 'This copy is not yours.']);
        }

        if (! in_array($migration->status, ['queued', 'failed', 'mismatch'], true)) {
            throw ValidationException::withMessages(['migration' => 'Only a copy that did not finish can continue.']);
        }

        $target = $migration->mailAccount;

        if (! $target instanceof MailAccount) {
            throw ValidationException::withMessages(['migration' => 'The mailbox of this copy is gone.']);
        }

        $migration->forceFill([
            'status' => 'queued',
            'log' => null,
            'finished_at' => null,
            'resumed_at' => now(),
        ])->save();

        $task = $this->tasks->queue(
            $actor,
            'mail',
            'Copy more mail from '.$migration->source_user.' to '.$target->email,
            $this->command($migration, $target),
        );

        return ['migration' => $migration->refresh(), 'task' => $task];
    }

    /**
     * Compare the number of copied messages with the number of the old
     * mailbox, so a copy that lost mail is seen before the old mailbox is
     * closed.
     *
     * @return array{ok: bool, messages: int, expected: int}
     */
    public function verify(User $actor, MailMigration $migration): array
    {
        if (! $actor->isAdmin() && (int) $migration->user_id !== $actor->id) {
            throw ValidationException::withMessages(['migration' => 'This copy is not yours.']);
        }

        $expected = (int) $migration->expected_messages;

        if ($expected <= 0) {
            throw ValidationException::withMessages(['migration' => 'Record the number of messages of the old mailbox first.']);
        }

        $ok = (int) $migration->messages >= $expected;

        $migration->forceFill(['status' => $ok ? 'verified' : 'mismatch'])->save();

        return ['ok' => $ok, 'messages' => (int) $migration->messages, 'expected' => $expected];
    }

    /**
     * How much of the old mailbox is copied, in percent.
     */
    public function progress(MailMigration $migration): int
    {
        $expected = (int) $migration->expected_messages;

        if ($expected > 0) {
            return (int) min(100, round(((int) $migration->messages / $expected) * 100));
        }

        return in_array($migration->status, ['done', 'verified'], true) ? 100 : 0;
    }

    public function fail(MailMigration $migration, string $reason): MailMigration
    {
        $migration->forceFill([
            'status' => 'failed',
            'log' => substr($reason, 0, 20000),
            'finished_at' => now(),
        ])->save();

        return $migration;
    }

    /**
     * @return Collection<int, MailMigration>
     */
    public function forUser(User $actor): Collection
    {
        return MailMigration::query()
            ->when(! $actor->isAdmin(), fn ($query) => $query->where('user_id', $actor->id))
            ->latest('id')
            ->limit(50)
            ->get();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(User $actor): array
    {
        return $this->forUser($actor)->map(fn (MailMigration $migration): array => [
            'id' => $migration->id,
            'from' => $migration->source_user,
            'to' => $migration->mailAccount?->email,
            'status' => $migration->status,
            'messages' => $migration->messages,
            'expected' => (int) $migration->expected_messages,
            'percent' => $this->progress($migration),
            'accountId' => $migration->mail_account_id,
            'resumed' => $migration->resumed_at?->diffForHumans(),
            'started' => $migration->started_at?->diffForHumans(),
        ])->values()->all();
    }

    /**
     * @return array<int, string>
     */
    public function command(MailMigration $migration, MailAccount $target): array
    {
        return $this->step(
            (string) $migration->source_host,
            (int) $migration->source_port,
            (string) $migration->source_user,
            (string) $migration->source_password,
            $target->email,
            (string) $target->password,
        );
    }

    /**
     * The same step with both passwords hidden, for a dry run.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, string>
     */
    public function preview(MailAccount $target, array $data): array
    {
        return $this->step(
            trim((string) ($data['source_host'] ?? '')),
            (int) ($data['source_port'] ?? 993),
            trim((string) ($data['source_user'] ?? '')),
            '***',
            $target->email,
            '***',
        );
    }

    /**
     * @return array<int, string>
     */
    private function step(string $host, int $port, string $user, string $password, string $target, string $targetPassword): array
    {
        $logDir = storage_path('app/private/mail/migrations');

        if (! is_dir($logDir)) {
            mkdir($logDir, 0750, true);
        }

        return [
            'imapsync'
                .' --host1 '.escapeshellarg($host)
                .' --port1 '.$port
                .' --ssl1'
                .' --user1 '.escapeshellarg($user)
                .' --password1 '.escapeshellarg($password)
                .' --host2 127.0.0.1 --port2 993 --ssl2'
                .' --user2 '.escapeshellarg($target)
                .' --password2 '.escapeshellarg($targetPassword)
                .' --automap --skipsize --nofoldersizes'
                .' --logdir '.escapeshellarg($logDir),
        ];
    }
}
