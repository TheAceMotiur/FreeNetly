<?php

namespace App\Support;

use App\Exceptions\IntegrationException;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\FreeNetlyClient;
use Throwable;

/**
 * Follows up overdue invoices: reminders on day 1, 3 and 7. On day 7 the
 * hosting service behind an unpaid renewal invoice is suspended when the
 * admin turned that option on. Paying the invoice resumes it.
 */
class Dunning
{
    /**
     * @return array{reminded: int, suspended: int}
     */
    public static function run(): array
    {
        $invoices = Invoice::with(['user', 'orders'])
            ->where('status', 'unpaid')
            ->whereNotNull('due_date')
            ->where('dunning_stage', '<', 7)
            ->get();

        $reminded = 0;
        $suspended = 0;

        foreach ($invoices as $invoice) {
            $days = (int) $invoice->due_date->copy()->startOfDay()->diffInDays(today(), false);

            if ($days < 1) {
                continue;
            }

            $stage = (int) $invoice->dunning_stage;
            $nextStage = 0;

            if ($days >= 7 && $stage < 7) {
                $nextStage = 7;
            } elseif ($days >= 3 && $stage < 3) {
                $nextStage = 3;
            } elseif ($days >= 1 && $stage < 1) {
                $nextStage = 1;
            }

            if ($nextStage === 0) {
                continue;
            }

            $autoSuspend = Settings::get('auto_suspend_overdue') === '1';

            if ($nextStage === 7 && $autoSuspend) {
                $suspended += self::suspendHostingFor($invoice);
            }

            if ($invoice->user?->email) {
                Notifier::overdueInvoice($invoice, $nextStage, $suspended > 0 && $nextStage === 7);
                $reminded++;
            }

            $invoice->update([
                'dunning_stage' => $nextStage,
                'reminded_at' => now(),
            ]);

            Activity::log('invoice.dunning', 'Overdue notice '.$nextStage.' sent for invoice '.$invoice->number, [
                'invoice_id' => $invoice->id,
                'stage' => $nextStage,
            ]);
        }

        return ['reminded' => $reminded, 'suspended' => $suspended];
    }

    /**
     * Resume hosting accounts that were suspended for this invoice and clear the flag.
     */
    public static function resumeHostingFor(Invoice $invoice): int
    {
        $resumed = 0;

        foreach ($invoice->orders()->where('status', 'pending')->get() as $order) {
            $meta = $order->meta ?? [];

            if (empty($meta['renewal']) || ($meta['target_type'] ?? null) !== 'hosting') {
                continue;
            }

            $original = Order::find($meta['target_id'] ?? null);

            if (! $original || empty($original->meta['overdue_suspended'])) {
                continue;
            }

            $account = HostingAccount::where('user_id', $original->user_id)
                ->where('domain', $original->domain)
                ->first();

            if ($account && $account->remote_id) {
                $client = FreeNetlyClient::forAccount($account);

                if (! $client->configured()) {
                    continue;
                }

                try {
                    $client->resumeAccount($account->remote_id);
                } catch (IntegrationException) {
                    // Keep the flag so the next paid invoice or admin can retry.
                    continue;
                }
            }

            if ($account) {
                $account->update(['status' => 'active', 'suspended_at' => null, 'suspend_reason' => null]);
            }

            $originalMeta = $original->meta ?? [];
            unset($originalMeta['overdue_suspended']);
            $original->update(['meta' => $originalMeta]);
            $resumed++;
        }

        return $resumed;
    }

    private static function suspendHostingFor(Invoice $invoice): int
    {
        $suspended = 0;

        foreach ($invoice->orders()->where('status', 'pending')->get() as $order) {
            $meta = $order->meta ?? [];

            if (empty($meta['renewal']) || ($meta['target_type'] ?? null) !== 'hosting') {
                continue;
            }

            $original = Order::find($meta['target_id'] ?? null);

            if (! $original || $original->status !== 'active' || ! empty($original->meta['overdue_suspended'])) {
                continue;
            }

            $account = HostingAccount::where('user_id', $original->user_id)
                ->where('domain', $original->domain)
                ->first();

            if ($account && $account->remote_id) {
                $client = FreeNetlyClient::forAccount($account);

                if (! $client->configured()) {
                    continue;
                }

                try {
                    $client->suspendAccount($account->remote_id);
                } catch (Throwable $exception) {
                    report($exception);

                    continue;
                }

                $account->update([
                    'status' => 'suspended',
                    'suspended_at' => now(),
                    'suspend_reason' => 'Overdue invoice '.$invoice->number,
                ]);
            }

            $originalMeta = $original->meta ?? [];
            $originalMeta['overdue_suspended'] = now()->toIso8601String();
            $original->update(['meta' => $originalMeta]);
            $suspended++;
        }

        return $suspended;
    }
}
