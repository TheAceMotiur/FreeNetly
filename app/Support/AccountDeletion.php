<?php

namespace App\Support;

use App\Models\HostingAccount;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Remove the personal details of a customer account after a staff member
 * approves a delete request. Invoices and the money history stay for the
 * books, but they no longer point to a real person.
 */
class AccountDeletion
{
    /**
     * @return array{orders: int, tickets: int, accounts: int}
     */
    public static function anonymize(User $user): array
    {
        return DB::transaction(function () use ($user) {
            $fresh = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            $orders = Order::where('user_id', $fresh->id)->where('status', 'active')->update(['status' => 'cancelled']);

            $accounts = HostingAccount::where('user_id', $fresh->id)->where('status', '!=', 'suspended')->update([
                'status' => 'suspended',
                'suspended_at' => now(),
                'suspend_reason' => 'Account closed on customer request',
            ]);

            $tickets = Ticket::where('user_id', $fresh->id)->where('status', '!=', 'closed')->update([
                'status' => 'closed',
                'closed_at' => now(),
            ]);

            $fresh->forceFill([
                'name' => 'Deleted user',
                'email' => 'deleted+'.$fresh->id.'-'.strtolower(Str::random(10)).'@deleted.invalid',
                'password' => Str::random(48),
                'two_factor_login' => false,
                'two_factor_secret' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_backup_codes' => null,
                'two_factor_code' => null,
                'two_factor_expires_at' => null,
                'referral_code' => null,
                'referred_by' => null,
                'remember_token' => null,
                'deletion_requested_at' => null,
                'anonymized_at' => now(),
            ])->save();

            return [
                'orders' => $orders,
                'tickets' => $tickets,
                'accounts' => $accounts,
            ];
        });
    }

    /**
     * All personal data FreeNetly holds about a customer, for the export file.
     *
     * @return array<string, mixed>
     */
    public static function export(User $user): array
    {
        $user->load([
            'orders.invoice',
            'domains',
            'hostingAccounts',
            'invoices.orders',
            'tickets.messages',
            'creditTransactions',
            'refundRequests',
        ]);

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
                'two_step_login' => (bool) $user->two_factor_login,
                'authenticator_app' => $user->hasTotp(),
                'referral_code' => $user->referral_code,
                'credit_balance' => Credit::balance($user),
            ],
            'orders' => $user->orders->map(fn (Order $order) => [
                'id' => $order->id,
                'type' => $order->type,
                'item_name' => $order->item_name,
                'domain' => $order->domain,
                'amount' => (float) $order->amount,
                'status' => $order->status,
                'renews_at' => $order->renews_at?->toDateString(),
                'created_at' => $order->created_at?->toIso8601String(),
                'invoice' => $order->invoice?->number,
            ])->values()->all(),
            'invoices' => $user->invoices->map(fn ($invoice) => [
                'number' => $invoice->number,
                'amount' => (float) $invoice->amount,
                'discount' => (float) $invoice->discount,
                'credit_used' => (float) $invoice->credit_used,
                'tax_amount' => (float) $invoice->tax_amount,
                'status' => $invoice->status,
                'due_date' => $invoice->due_date?->toDateString(),
                'paid_at' => $invoice->paid_at?->toIso8601String(),
                'items' => $invoice->orders->map(fn ($order) => [
                    'item_name' => $order->item_name,
                    'amount' => (float) $order->amount,
                    'status' => $order->status,
                ])->values()->all(),
            ])->values()->all(),
            'domains' => $user->domains->map(fn ($domain) => [
                'name' => $domain->name,
                'status' => $domain->status,
                'registered_at' => $domain->registered_at?->toDateString(),
                'expires_at' => $domain->expires_at?->toDateString(),
            ])->values()->all(),
            'hosting_accounts' => $user->hostingAccounts->map(fn ($account) => [
                'domain' => $account->domain,
                'username' => $account->username,
                'package' => $account->package,
                'status' => $account->status,
                'started_at' => $account->started_at?->toDateString(),
            ])->values()->all(),
            'tickets' => $user->tickets->map(fn ($ticket) => [
                'id' => $ticket->id,
                'subject' => $ticket->subject,
                'status' => $ticket->status,
                'created_at' => $ticket->created_at?->toIso8601String(),
                'messages' => $ticket->messages->map(fn ($message) => [
                    'from' => $message->is_staff ? 'support' : 'you',
                    'body' => $message->body,
                    'created_at' => $message->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all(),
            'credit_history' => $user->creditTransactions->map(fn ($transaction) => [
                'amount' => (float) $transaction->amount,
                'type' => $transaction->type,
                'description' => $transaction->description,
                'created_at' => $transaction->created_at?->toIso8601String(),
            ])->values()->all(),
            'refund_requests' => $user->refundRequests->map(fn ($refund) => [
                'type' => $refund->type,
                'status' => $refund->status,
                'amount' => $refund->amount !== null ? (float) $refund->amount : null,
                'reason' => $refund->reason,
                'created_at' => $refund->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }
}
