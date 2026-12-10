<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\MailAccount;
use App\Models\MailQuarantine;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Held mail for one mailbox. A message stays here until the owner releases or
 * removes it, so a false positive is not lost.
 */
class SpamQuarantine
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly MailOps $mail,
    ) {}

    /**
     * @param  array{sender?: string|null, subject?: string|null, score: int, size_bytes?: int, path?: string|null}  $item
     */
    public function hold(MailAccount $account, array $item): ?MailQuarantine
    {
        if (! $account->spam_filter) {
            return null;
        }

        $score = max(0, (int) ($item['score'] ?? 0));

        if ($score < $this->threshold($account)) {
            return null;
        }

        return MailQuarantine::query()->create([
            'mail_account_id' => $account->id,
            'user_id' => $account->user_id,
            'path' => $item['path'] ?? null,
            'sender' => isset($item['sender']) ? substr((string) $item['sender'], 0, 190) : null,
            'subject' => isset($item['subject']) ? substr((string) $item['subject'], 0, 190) : null,
            'score' => $score,
            'size_bytes' => max(0, (int) ($item['size_bytes'] ?? 0)),
            'status' => 'held',
            'created_at' => now(),
        ]);
    }

    public function threshold(MailAccount $account): int
    {
        return max(1, min(20, (int) ($account->spam_score ?: 5)));
    }

    public function setThreshold(MailAccount $account, User $actor, int $score): MailAccount
    {
        if ($score < 1 || $score > 20) {
            throw ValidationException::withMessages(['score' => 'Use a score from 1 (strict) to 20 (loose).']);
        }

        $account->forceFill(['spam_score' => $score])->save();
        app(Auditor::class)->record($actor, 'mail.spam_score', $account, ['score' => $score]);

        return $account;
    }

    public function release(MailQuarantine $item, User $actor): HostTask
    {
        if ((int) $item->user_id !== $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['message' => 'This message is not yours.']);
        }

        $item->forceFill(['status' => 'released'])->save();

        return $this->tasks->queue($actor, 'mail', 'Release a held message for '.($item->mailAccount?->email ?? 'a mailbox'), [
            'sa-learn --ham '.escapeshellarg((string) $item->path),
            'test -n '.escapeshellarg((string) $item->path).' && mv '.escapeshellarg((string) $item->path)
                .' '.escapeshellarg($this->mail->mailboxPath($item->mailAccount).'/new/'),
        ]);
    }

    public function discard(MailQuarantine $item, User $actor): HostTask
    {
        if ((int) $item->user_id !== $actor->id && ! $actor->isAdmin()) {
            throw ValidationException::withMessages(['message' => 'This message is not yours.']);
        }

        $item->forceFill(['status' => 'deleted'])->save();

        return $this->tasks->queue($actor, 'mail', 'Remove a held message', [
            'sa-learn --spam '.escapeshellarg((string) $item->path),
            'rm -f '.escapeshellarg((string) $item->path),
        ]);
    }

    /**
     * Read the messages SpamAssassin moved into the held folder of one mailbox
     * and keep the ones at or above its score. The file stays where it is, so
     * a release can put it back in the inbox.
     *
     * @return int the number of new held messages
     */
    public function intake(MailAccount $account): int
    {
        if (! $account->spam_filter) {
            return 0;
        }

        $directory = $this->directory($account);

        if (! is_dir($directory)) {
            return 0;
        }

        $held = 0;

        foreach (scandir($directory) ?: [] as $name) {
            $path = $directory.'/'.$name;

            if ($name === '.' || $name === '..' || ! is_file($path)) {
                continue;
            }

            if (MailQuarantine::query()->where('path', $path)->exists()) {
                continue;
            }

            $headers = $this->headers($path);
            $score = (int) ceil((float) ($headers['x-spam-score'] ?? 0));

            if ($this->hold($account, [
                'path' => $path,
                'sender' => $headers['from'] ?? null,
                'subject' => $headers['subject'] ?? null,
                'score' => max($score, $this->threshold($account)),
                'size_bytes' => (int) filesize($path),
            ]) !== null) {
                $held++;
            }
        }

        return $held;
    }

    /**
     * The folder the mail server keeps held mail in for this mailbox.
     */
    public function directory(MailAccount $account): string
    {
        return storage_path((string) config('panel.mail.quarantine', 'app/private/mail/quarantine').'/'.$account->id);
    }

    public function purge(int $days = 30): int
    {
        return MailQuarantine::query()
            ->where('status', 'held')
            ->where('created_at', '<', now()->subDays(max(1, $days)))
            ->delete();
    }

    /**
     * @return Collection<int, MailQuarantine>
     */
    public function held(MailAccount $account): Collection
    {
        return MailQuarantine::query()
            ->where('mail_account_id', $account->id)
            ->where('status', 'held')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }

    /**
     * @return array<string, string>
     */
    private function headers(string $path): array
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        $headers = [];
        $last = null;

        while (($line = fgets($handle)) !== false) {
            $line = rtrim($line, "\r\n");

            if ($line === '') {
                break;
            }

            if (preg_match('/^\s+(.*)$/', $line, $match) === 1 && $last !== null) {
                $headers[$last] .= ' '.trim($match[1]);

                continue;
            }

            if (preg_match('/^([A-Za-z-]+):\s*(.*)$/', $line, $match) !== 1) {
                continue;
            }

            $last = strtolower($match[1]);
            $headers[$last] = trim($match[2]);
        }

        fclose($handle);

        return $headers;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function payload(MailAccount $account): array
    {
        return $this->held($account)->map(fn (MailQuarantine $item): array => [
            'id' => $item->id,
            'sender' => $item->sender,
            'subject' => $item->subject,
            'score' => $item->score,
            'sizeKb' => (int) ceil($item->size_bytes / 1024),
            'at' => $item->created_at?->diffForHumans(),
        ])->values()->all();
    }
}
