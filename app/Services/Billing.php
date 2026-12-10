<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Simple invoices for resellers and their clients: make, pay, prorate, remind.
 * It is not a tax engine; WHMCS can stay the book of record.
 */
class Billing
{
    public function __construct(
        private readonly PanelMailer $mail,
        private readonly Auditor $audit,
    ) {}

    /**
     * @param  array<int, array{label: string, amount_cents: int, qty?: int}>  $lines
     */
    public function invoice(User $user, array $lines, ?CarbonInterface $due = null, string $currency = 'USD'): Invoice
    {
        $total = 0;

        foreach ($lines as $line) {
            if (! filled($line['label'] ?? null) || (int) ($line['amount_cents'] ?? 0) < 0) {
                throw ValidationException::withMessages(['lines' => 'Each line needs a label and a positive amount.']);
            }

            $total += (int) $line['amount_cents'] * max(1, (int) ($line['qty'] ?? 1));
        }

        if ($total <= 0) {
            throw ValidationException::withMessages(['lines' => 'The invoice needs an amount.']);
        }

        return Invoice::query()->create([
            'user_id' => $user->id,
            'number' => 'INV-'.strtoupper(Str::random(8)),
            'currency' => $currency,
            'amount_cents' => $total,
            'status' => 'open',
            'lines' => array_map(fn (array $line): array => [
                'label' => (string) $line['label'],
                'amount_cents' => (int) $line['amount_cents'],
                'qty' => max(1, (int) ($line['qty'] ?? 1)),
            ], $lines),
            'due_at' => $due ?? now()->addDays(7),
        ]);
    }

    /**
     * Self-service renewal: open the invoice again and move the due date.
     */
    public function renew(Invoice $invoice, int $days = 30): Invoice
    {
        if ($invoice->status === 'paid') {
            throw ValidationException::withMessages(['invoice' => 'This invoice is already paid.']);
        }

        $invoice->update([
            'status' => 'open',
            'due_at' => now()->addDays(max(1, $days)),
        ]);

        $this->audit->record($invoice->user, 'billing.renew', $invoice, ['days' => $days]);

        return $invoice;
    }

    /**
     * Self-service cancellation: the account stops at the end of the period.
     */
    public function cancel(User $user, ?string $reason = null): User
    {
        $user->forceFill(['cancel_at' => now()->addDays(30)])->save();
        $this->audit->record($user, 'account.cancel', $user, ['reason' => $reason]);

        $this->mail->send(
            $user,
            'Your hosting account is set to close',
            'The account will close on '.$user->cancel_at?->toDateString().'. Reply to keep it open.',
        );

        return $user;
    }

    public function resume(User $user): User
    {
        $user->forceFill(['cancel_at' => null])->save();
        $this->audit->record($user, 'account.resume', $user);

        return $user;
    }

    public function markPaid(Invoice $invoice): Invoice
    {
        $invoice->update(['status' => 'paid', 'paid_at' => now()]);

        return $invoice;
    }

    public function prorate(?Plan $from, Plan $to, int $daysLeft, int $daysInPeriod = 30): int
    {
        $daysLeft = max(0, min($daysInPeriod, $daysLeft));
        $old = (int) ($from?->price_cents ?? 0);
        $new = (int) ($to->price_cents ?? 0);
        $diff = $new - $old;

        if ($diff === 0) {
            return 0;
        }

        return (int) round($diff / max(1, $daysInPeriod) * $daysLeft);
    }

    /**
     * @return array<int, Invoice>
     */
    public function overdue(): array
    {
        $invoices = Invoice::query()
            ->where('status', 'open')
            ->where('due_at', '<', now()->subDays(3))
            ->get()
            ->all();

        foreach ($invoices as $invoice) {
            $invoice->update(['status' => 'overdue']);
            $this->mail->send(
                $invoice->user,
                'Invoice '.$invoice->number.' is overdue',
                'The invoice for '.$invoice->amount().' was due on '.$invoice->due_at?->toDateString().'.',
            );
        }

        return $invoices;
    }

    /**
     * @return array<string, mixed>
     */
    public function whmcsPayload(User $user): array
    {
        return [
            'username' => $user->username,
            'email' => $user->email,
            'plan' => $user->plan?->name,
            'status' => $user->isSuspended() ? 'Suspended' : 'Active',
            'limits' => [
                'websites' => $user->max_websites,
                'databases' => $user->max_databases,
                'mailboxes' => $user->max_mailboxes,
                'disk_mb' => $user->max_disk_mb,
                'bandwidth_mb' => $user->max_bandwidth_mb,
            ],
            'server' => $user->server?->hostname,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function applyWhmcs(User $user, array $data): User
    {
        $limits = (array) ($data['limits'] ?? []);
        $allowed = ['websites' => 'max_websites', 'databases' => 'max_databases', 'mailboxes' => 'max_mailboxes', 'disk_mb' => 'max_disk_mb', 'bandwidth_mb' => 'max_bandwidth_mb'];

        $attributes = [];

        foreach ($allowed as $key => $column) {
            if (array_key_exists($key, $limits)) {
                $attributes[$column] = max(0, (int) $limits[$key]);
            }
        }

        if (filled($data['email'] ?? null)) {
            $attributes['email'] = (string) $data['email'];
        }

        if (($data['status'] ?? null) === 'Suspended') {
            $attributes['suspended_at'] = now();
        }

        if (($data['status'] ?? null) === 'Active') {
            $attributes['suspended_at'] = null;
        }

        $user->forceFill($attributes)->save();

        return $user;
    }
}
