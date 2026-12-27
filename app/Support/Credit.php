<?php

namespace App\Support;

use App\Models\CreditTransaction;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Account credit: money a customer earned from referrals, refunds or staff
 * adjustments. Credit is applied to the next invoice at checkout.
 */
class Credit
{
    public static function balance(User $user): float
    {
        return round(max(0.0, (float) $user->credit_balance), 2);
    }

    /**
     * Add credit to an account and record it in the ledger.
     */
    public static function add(User $user, float $amount, string $type, string $description, array $extra = []): ?CreditTransaction
    {
        $amount = round($amount, 2);

        if ($amount <= 0) {
            return null;
        }

        return DB::transaction(function () use ($user, $amount, $type, $description, $extra) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();

            if (! $locked) {
                return null;
            }

            $locked->forceFill([
                'credit_balance' => round((float) $locked->credit_balance + $amount, 2),
            ])->save();

            $user->setAttribute('credit_balance', $locked->credit_balance);
            $user->syncOriginalAttribute('credit_balance');

            return CreditTransaction::create([
                'user_id' => $locked->id,
                'amount' => $amount,
                'type' => $type,
                'description' => mb_substr($description, 0, 500),
                'invoice_id' => isset($extra['invoice_id']) ? (int) $extra['invoice_id'] : null,
                'referred_user_id' => isset($extra['referred_user_id']) ? (int) $extra['referred_user_id'] : null,
            ]);
        });
    }

    /**
     * Use the locked user's credit on an invoice. Must run inside a database
     * transaction where the user row is locked for update. Returns the amount
     * actually used.
     */
    public static function useLocked(User $locked, float $upTo, Invoice $invoice, string $description = 'Used on invoice'): float
    {
        $available = self::balance($locked);
        $used = round(min($available, max(0.0, $upTo)), 2);

        if ($used <= 0) {
            return 0.0;
        }

        $locked->forceFill([
            'credit_balance' => round($available - $used, 2),
        ])->save();

        CreditTransaction::create([
            'user_id' => $locked->id,
            'amount' => -$used,
            'type' => 'invoice',
            'description' => $description.' '.$invoice->number,
            'invoice_id' => $invoice->id,
        ]);

        return $used;
    }

    /**
     * Total credit the shop gave out and credit customers used.
     *
     * @return array{given: float, used: float}
     */
    public static function totals(): array
    {
        try {
            $given = (float) CreditTransaction::where('amount', '>', 0)->sum('amount');
            $used = abs((float) CreditTransaction::where('amount', '<', 0)->sum('amount'));

            return ['given' => round($given, 2), 'used' => round($used, 2)];
        } catch (Throwable) {
            return ['given' => 0.0, 'used' => 0.0];
        }
    }
}
