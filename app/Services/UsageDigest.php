<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Invoice;
use App\Models\User;

/**
 * One note a month with the use of an account: disk, traffic, sites and
 * mailboxes, plus the invoices that are still open. It is a summary, not a
 * bill, and the owner can turn it off with PANEL_USAGE_DIGEST=false.
 */
class UsageDigest
{
    public function __construct(
        private readonly AccountLimits $limits,
        private readonly PanelMailer $mail,
    ) {}

    public function send(User $user): bool
    {
        if (! (bool) config('panel.digest.enabled', true)) {
            return false;
        }

        $rows = $this->limits->summary($user);
        $invoices = Invoice::query()
            ->where('user_id', $user->id)
            ->whereIn('status', ['open', 'overdue'])
            ->get();

        $lines = [
            'Hello '.$user->name.',',
            '',
            'This is your hosting use for '.now()->format('F Y').':',
            '',
        ];

        foreach (['disk_mb' => 'Disk (MB)', 'bandwidth_mb' => 'Traffic (MB)', 'websites' => 'Websites', 'mailboxes' => 'Mailboxes'] as $key => $label) {
            $row = $rows[$key] ?? null;

            if ($row === null) {
                continue;
            }

            $lines[] = '- '.$label.': '.$row['used'].' of '.$row['limit'].' used ('.$row['percent'].'%).';
        }

        if ($user->isReseller()) {
            $lines[] = '- Client accounts: '.$user->clients()->count().' of '.$user->clientQuota().'.';
        }

        if ($invoices->isNotEmpty()) {
            $total = number_format($invoices->sum('amount_cents') / 100, 2);
            $lines[] = '- Open invoices: '.$invoices->count().' for '.$invoices->first()?->currency.' '.$total.'.';
        }

        $lines[] = '';
        $lines[] = 'Open the panel: '.url('/');
        $lines[] = 'Set PANEL_USAGE_DIGEST=false on the server to stop this note.';

        $this->mail->queue($user, 'Your hosting use in '.now()->format('F'), implode("\n", $lines));

        return true;
    }

    /**
     * @return int number of notes put on the queue
     */
    public function sendAll(): int
    {
        $sent = 0;

        User::query()
            ->whereNull('suspended_at')
            ->whereIn('role', [UserRole::User->value, UserRole::Reseller->value])
            ->orderBy('id')
            ->chunk(200, function ($users) use (&$sent): void {
                foreach ($users as $user) {
                    $sent += $this->send($user) ? 1 : 0;
                }
            });

        return $sent;
    }
}
