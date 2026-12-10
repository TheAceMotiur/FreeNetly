<?php

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Alert;
use App\Models\User;

/**
 * One alert and one mail for a failed scheduled step. Every administrator gets
 * the alert, and one kind is raised only once a day, so a broken host does not
 * fill the inbox.
 */
class ScheduleAlerts
{
    public function __construct(private readonly PanelMailer $mailer) {}

    /**
     * One alert and one mail for one account, once a day per kind.
     */
    public function raiseForUser(User $user, string $kind, string $message, string $level = 'error'): bool
    {
        $exists = Alert::query()
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->where('created_at', '>=', now()->subDay())
            ->exists();

        if ($exists) {
            return false;
        }

        Alert::query()->create([
            'user_id' => $user->id,
            'kind' => $kind,
            'level' => $level,
            'message' => $message,
        ]);

        $this->mailer->scheduleFailed($user, [$message]);

        return true;
    }

    /**
     * @param  array<int, string>  $lines
     */
    public function raise(string $kind, array $lines): int
    {
        if ($lines === []) {
            return 0;
        }

        $admins = User::query()
            ->where('role', UserRole::Admin->value)
            ->whereNull('suspended_at')
            ->get();

        $sent = 0;

        foreach ($admins as $admin) {
            $exists = Alert::query()
                ->where('user_id', $admin->id)
                ->where('kind', $kind)
                ->where('created_at', '>=', now()->subDay())
                ->exists();

            if ($exists) {
                continue;
            }

            Alert::query()->create([
                'user_id' => $admin->id,
                'kind' => $kind,
                'level' => 'error',
                'message' => implode(' ', $lines),
            ]);

            $this->mailer->scheduleFailed($admin, $lines);
            $sent++;
        }

        return $sent;
    }
}
