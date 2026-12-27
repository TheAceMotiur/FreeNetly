<?php

namespace App\Support;

use App\Models\DomainTransfer;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * One daily email to the staff with the work that needs a person: new
 * tickets, paid orders, stuck payments, open refund requests and transfers.
 */
class StaffAlerts
{
    public static function enabled(): bool
    {
        return Settings::get('staff_digest', '1') === '1';
    }

    /**
     * @return list<string>
     */
    public static function recipients(): array
    {
        $emails = User::whereIn('role', ['admin', 'support', 'billing'])
            ->whereNull('anonymized_at')
            ->pluck('email')
            ->all();

        if ($emails === []) {
            $emails[] = Notifier::adminEmail();
        }

        $clean = [];

        foreach ($emails as $email) {
            $email = strtolower(trim((string) $email));

            if ($email !== '' && ! str_ends_with($email, '@deleted.invalid')) {
                $clean[] = $email;
            }
        }

        return array_values(array_unique($clean));
    }

    /**
     * @return array{tickets: mixed, orders: mixed, stuck: mixed, refunds: mixed, transfers: mixed, since: Carbon, until: Carbon}
     */
    public static function digestData(?Carbon $since = null): array
    {
        $until = now();
        $since = $since ?? $until->copy()->subDay();

        $tickets = Ticket::with('user')
            ->where('created_at', '>=', $since)
            ->latest()
            ->get();

        $orders = Order::with('user')
            ->whereHas('invoice', fn ($query) => $query->where('status', 'paid')->where('paid_at', '>=', $since))
            ->latest()
            ->get();

        $stuck = Invoice::with('user')
            ->where('status', 'paid')
            ->where('paid_at', '<=', now()->subHour())
            ->whereHas('orders', fn ($query) => $query->where('status', 'pending'))
            ->latest()
            ->get();

        $refunds = RefundRequest::with('user')
            ->where('status', 'pending')
            ->latest()
            ->get();

        $transfers = DomainTransfer::with('user')
            ->whereIn('status', ['pending', 'submitted', 'in_progress', 'code_ready'])
            ->latest()
            ->get();

        return [
            'tickets' => $tickets,
            'orders' => $orders,
            'stuck' => $stuck,
            'refunds' => $refunds,
            'transfers' => $transfers,
            'since' => $since,
            'until' => $until,
        ];
    }

    /**
     * @return array{sent: int, data: array<string, mixed>}
     */
    public static function send(?Carbon $since = null): array
    {
        $data = self::digestData($since);
        $recipients = self::recipients();

        if ($recipients === []) {
            return ['sent' => 0, 'data' => $data];
        }

        $sent = Notifier::staffDigest($recipients, $data);

        return ['sent' => $sent, 'data' => $data];
    }
}
