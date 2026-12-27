<?php

namespace App\Console\Commands;

use App\Models\HostingPlan;
use App\Models\Order;
use App\Support\Notifier;
use App\Support\Tax;
use Illuminate\Console\Command;

class SendAutoRenewNotices extends Command
{
    protected $signature = 'orders:auto-renew-notice';

    protected $description = 'Email customers before an auto-renew charge is taken';

    public function handle(): int
    {
        $orders = Order::with('user')
            ->where('type', 'hosting')
            ->where('status', 'active')
            ->where('auto_renew', true)
            ->whereNotNull('renews_at')
            ->where('renews_at', '<=', now()->addDays(3)->endOfDay())
            ->whereNull('auto_renew_noticed_at')
            ->get();

        $sent = 0;

        foreach ($orders as $order) {
            if (! $order->user?->email) {
                continue;
            }

            $plan = $order->hosting_plan_id ? HostingPlan::find($order->hosting_plan_id) : null;
            $amount = round((float) ($plan?->price ?? $order->amount), 2);

            if ($amount <= 0) {
                continue;
            }

            $total = round($amount + Tax::on($amount), 2);

            Notifier::autoRenewNotice($order, $total);

            $order->forceFill(['auto_renew_noticed_at' => now()])->save();
            $sent++;
        }

        $this->info('Auto-renew notices sent: '.$sent.'.');

        return self::SUCCESS;
    }
}
