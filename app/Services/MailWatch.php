<?php

namespace App\Services;

use App\Enums\ResourceStatus;
use App\Models\MailAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * Watches the mail queue and the send rate of each mailbox. A mailbox over
 * its daily limit is stopped before the host address is listed as a spam
 * source.
 */
final class MailWatch
{
    public function __construct(
        private readonly MailOps $ops,
        private readonly PanelEvents $events,
        private readonly ScheduleAlerts $alerts,
        private readonly HostTaskService $tasks,
        private readonly PanelMailer $mailer,
    ) {}

    /**
     * @param  array{available: bool, message: string, count: int, items: array<int, array<string, mixed>>}|null  $queue
     * @return array{depth: int, blocked: array<int, string>, warned: array<int, string>, lines: array<int, string>}
     */
    public function run(?array $queue = null, int $limit = 200): array
    {
        $queue ??= $this->ops->queue();
        $depth = (int) ($queue['count'] ?? 0);
        $limitDepth = (int) config('panel.mail.queue_alert', 50);
        $lines = [];
        $blocked = [];

        if (($queue['available'] ?? false) && $depth > $limitDepth) {
            $lines[] = 'The mail queue holds '.$depth.' message(s), more than the limit of '.$limitDepth.'.';
        }

        $accounts = MailAccount::query()
            ->whereNotNull('daily_send_limit')
            ->whereNull('send_blocked_at')
            ->limit($limit)
            ->get();

        foreach ($accounts as $account) {
            $sent = $this->sentToday($account);
            $cap = (int) $account->daily_send_limit;

            if ($cap <= 0 || $sent <= $cap) {
                continue;
            }

            $this->block($account, $sent);
            $blocked[] = $account->email;
            $lines[] = $account->email.' sent '.$sent.' message(s) today with a limit of '.$cap.'. Its sending is stopped.';
        }

        $warned = [];

        foreach ($this->nearQuota($limit) as $account) {
            $used = $this->ops->usedMb($account);

            if ($used !== $account->disk_used_mb) {
                $account->forceFill(['disk_used_mb' => $used, 'usage_checked_at' => now()])->save();
            }

            if ($this->ops->warn($account, $used)) {
                $warned[] = $account->email;
            }
        }

        $this->events->record(
            'mail-watch',
            $lines === [] ? 'ok' : 'failed',
            $lines === [] ? 'The queue is '.$depth.' and no mailbox is over its limit.' : implode(' ', $lines),
            ['depth' => $depth, 'blocked' => $blocked, 'warned' => $warned],
        );

        if ($lines !== []) {
            $this->alerts->raise('mail-watch', $lines);
        }

        return ['depth' => $depth, 'blocked' => $blocked, 'warned' => $warned, 'lines' => $lines];
    }

    /**
     * A mailbox near its quota gets one note a week. A forward-only alias has
     * no mailbox, so it has no quota to watch.
     *
     * @return Collection<int, MailAccount>
     */
    private function nearQuota(int $limit): Collection
    {
        return MailAccount::query()
            ->where('forwarder', false)
            ->where('quota_mb', '>', 0)
            ->where('status', ResourceStatus::Active->value)
            ->limit($limit)
            ->get();
    }

    /**
     * Postfix writes one line for each delivery. The lines of today that carry
     * this address as the sender are the count of the day.
     */
    public function sentToday(MailAccount $account): int
    {
        $path = storage_path('app/private/mail/logs/'.$account->email.'.log');

        if (! is_file($path)) {
            return 0;
        }

        $today = now()->format('M j');
        $needle = 'from=<'.$account->email.'>';
        $count = 0;

        foreach (file($path, FILE_IGNORE_NEW_LINES) ?: [] as $line) {
            if (str_starts_with($line, $today) && str_contains($line, $needle)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Stop the mailbox and queue the Postfix rule that holds its mail back.
     */
    public function block(MailAccount $account, int $sent): void
    {
        $account->forceFill([
            'status' => ResourceStatus::Suspended,
            'suspended_reason' => 'Sending stopped: '.$sent.' message(s) today over the limit of '.$account->daily_send_limit.'.',
            'send_blocked_at' => now(),
        ])->save();

        $rule = $account->email.' REJECT This mailbox sent more mail than its daily limit allows';

        $task = $this->tasks->queue(
            $account->user,
            'mail',
            'Stop sending for '.$account->email,
            'echo '.escapeshellarg($rule).' >> /etc/postfix/sender_access'
                .' && postmap /etc/postfix/sender_access'
                .' && postconf -e '.escapeshellarg('smtpd_sender_restrictions=check_sender_access hash:/etc/postfix/sender_access')
                .' && systemctl reload postfix',
        );

        if ($account->user instanceof User) {
            $this->mailer->send(
                $account->user,
                'Sending from '.$account->email.' was stopped',
                'The mailbox sent '.$sent.' message(s) today with a limit of '.$account->daily_send_limit.'. Its sending is stopped until you check it. The host rule is task #'.$task->id.'.',
            );
        }
    }
}
