<?php

namespace App\Support;

use App\Mail\RenewalReminder;
use App\Models\Domain;
use App\Models\HostingPlan;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Mail;
use Throwable;

class RenewalReminders
{
    public const WINDOW_DAYS = 14;

    /**
     * Domains and hosting orders that expire in the next 14 days and were not
     * reminded in the last 14 days.
     *
     * @return array{domains: Collection<int, Domain>, orders: Collection<int, Order>}
     */
    public static function due(): array
    {
        $start = today();
        $end = today()->addDays(self::WINDOW_DAYS)->endOfDay();
        $remindedBefore = now()->subDays(self::WINDOW_DAYS);

        $domains = Domain::with('user')
            ->where('status', 'active')
            ->whereNotNull('expires_at')
            ->whereBetween('expires_at', [$start, $end])
            ->where(fn ($query) => $query->whereNull('renewal_reminded_at')->orWhere('renewal_reminded_at', '<', $remindedBefore))
            ->orderBy('expires_at')
            ->get();

        // Free plans do not renew, so they get no renewal email.
        $freePlanIds = HostingPlan::where('price', '<=', 0)->pluck('id')->all();

        $orders = Order::with('user')
            ->where('type', 'hosting')
            ->where('status', 'active')
            ->when($freePlanIds !== [], fn ($query) => $query->whereNotIn('hosting_plan_id', $freePlanIds))
            ->whereNotNull('renews_at')
            ->whereBetween('renews_at', [$start, $end])
            ->where(fn ($query) => $query->whereNull('renewal_reminded_at')->orWhere('renewal_reminded_at', '<', $remindedBefore))
            ->orderBy('renews_at')
            ->get()
            ->filter(fn (Order $order) => empty($order->meta['renewal']))
            ->values();

        return ['domains' => $domains, 'orders' => $orders];
    }

    /**
     * Send one reminder email per customer and mark the items as reminded.
     *
     * @return array{customers: int, items: int}
     */
    public static function send(): array
    {
        $due = self::due();
        $groups = [];

        foreach ($due['domains'] as $domain) {
            if ($domain->user?->email) {
                $groups[$domain->user_id]['domains'][] = $domain;
            }
        }

        foreach ($due['orders'] as $order) {
            if ($order->user?->email) {
                $groups[$order->user_id]['orders'][] = $order;
            }
        }

        $customers = 0;
        $items = 0;

        foreach ($groups as $group) {
            $domains = collect($group['domains'] ?? []);
            $orders = collect($group['orders'] ?? []);
            $user = $domains->first()?->user ?? $orders->first()?->user;

            if (! $user?->email) {
                continue;
            }

            try {
                Mail::to($user->email)->send(new RenewalReminder($user->name, $domains, $orders, self::WINDOW_DAYS));
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($domains->isNotEmpty()) {
                Domain::whereIn('id', $domains->pluck('id'))->update(['renewal_reminded_at' => now()]);
            }

            if ($orders->isNotEmpty()) {
                Order::whereIn('id', $orders->pluck('id'))->update(['renewal_reminded_at' => now()]);
            }

            $customers++;
            $items += $domains->count() + $orders->count();
        }

        return ['customers' => $customers, 'items' => $items];
    }
}
