<?php

namespace App\Support;

use App\Mail\AbandonedCart;
use App\Mail\AutoRenewNotice;
use App\Mail\ContactMessage;
use App\Mail\HostingReady;
use App\Mail\InvoicePaid;
use App\Mail\InvoiceReminder;
use App\Mail\LoginAlert;
use App\Mail\OrderPlaced;
use App\Mail\ReferralReward as ReferralRewardMail;
use App\Mail\RefundUpdate;
use App\Mail\RenewalReminder;
use App\Mail\StaffDigest;
use App\Mail\StatusUpdate;
use App\Mail\TicketActivity;
use App\Mail\UsageAlert;
use App\Models\EmailLog;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\RefundRequest;
use App\Models\StatusIncident;
use App\Models\StatusIncidentUpdate;
use App\Models\StatusSubscriber;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use App\Services\FreeNetlyClient;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

class Notifier
{
    public static function adminEmail(): string
    {
        try {
            $saved = Settings::get('admin_email');

            if (is_string($saved) && trim($saved) !== '') {
                return trim($saved);
            }
        } catch (Throwable) {
            // Settings table may not exist yet.
        }

        return User::where('is_admin', true)->orderBy('id')->value('email')
            ?? (string) config('mail.from.address');
    }

    /**
     * Send one email and write it to the email log. A failed send is logged
     * too, then the error goes to the caller.
     */
    private static function deliver(string $to, Mailable $mailable, ?User $user = null, ?Model $related = null): void
    {
        try {
            EmailTemplates::apply($mailable);
            Mail::to($to)->send($mailable);
            EmailLog::sent($to, $mailable, $user, $related);
        } catch (Throwable $exception) {
            EmailLog::failed($to, $mailable, $exception, $user, $related);

            throw $exception;
        }
    }

    /**
     * Send a plain alert to the admin email. The same key is sent at most once
     * per hour, so an outage does not flood the inbox.
     */
    public static function adminAlert(string $key, string $message): void
    {
        try {
            if (! Cache::add('admin_alert:'.$key, true, 3600)) {
                return;
            }

            $admin = self::adminEmail();

            if ($admin === '') {
                return;
            }

            Mail::raw($message, function ($mail) use ($admin, $key) {
                $mail->to($admin)->subject('FreeNetly alert: '.$key);
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function orderPlaced(Order $order, ?Invoice $invoice = null): void
    {
        $order->loadMissing('user');
        $email = $order->user?->email;

        try {
            if ($email) {
                self::deliver($email, new OrderPlaced($order, $invoice, false), $order->user, $order);
            }

            $admin = self::adminEmail();

            if ($admin !== '') {
                self::deliver($admin, new OrderPlaced($order, $invoice, true), null, $order);
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An order email could not be sent: '.$exception->getMessage());
        }
    }

    public static function invoicePaid(Invoice $invoice): void
    {
        $invoice->loadMissing('user');
        $email = $invoice->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new InvoicePaid($invoice), $invoice->user, $invoice);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A paid invoice email could not be sent: '.$exception->getMessage());
        }
    }

    public static function invoiceReminder(Invoice $invoice): void
    {
        $invoice->loadMissing('user');
        $email = $invoice->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new InvoiceReminder($invoice), $invoice->user, $invoice);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An invoice reminder could not be sent: '.$exception->getMessage());
        }
    }

    /**
     * Overdue invoice notice. Stage is the day number of the dunning step.
     */
    public static function overdueInvoice(Invoice $invoice, int $stage, bool $suspended = false): void
    {
        $invoice->loadMissing(['user', 'orders']);
        $email = $invoice->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new InvoiceReminder($invoice, $stage, $suspended), $invoice->user, $invoice);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An overdue invoice email could not be sent: '.$exception->getMessage());
        }
    }

    public static function renewalReminder(string $recipientName, string $email, $domains, $orders, int $days = 14): void
    {
        try {
            self::deliver($email, new RenewalReminder($recipientName, $domains, $orders, $days));
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A renewal reminder could not be sent: '.$exception->getMessage());
        }
    }

    public static function abandonedCart(string $email, string $restoreUrl, string $promoUrl, bool $hadPromo): void
    {
        try {
            self::deliver($email, new AbandonedCart($restoreUrl, $promoUrl, $hadPromo));
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An abandoned cart email could not be sent: '.$exception->getMessage());
        }
    }

    public static function referralReward(User $referrer, float $amount, string $friendName, float $balance): void
    {
        if (! $referrer->email) {
            return;
        }

        try {
            self::deliver($referrer->email, new ReferralRewardMail($referrer, $amount, $friendName, $balance), $referrer);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A referral reward email could not be sent: '.$exception->getMessage());
        }
    }

    public static function refundUpdate(RefundRequest $refundRequest): void
    {
        $refundRequest->loadMissing(['user', 'invoice', 'order']);
        $email = $refundRequest->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new RefundUpdate($refundRequest), $refundRequest->user, $refundRequest->invoice ?? $refundRequest->order);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A refund update email could not be sent: '.$exception->getMessage());
        }
    }

    public static function autoRenewNotice(Order $order, float $amount): void
    {
        $order->loadMissing('user');
        $email = $order->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new AutoRenewNotice($order, $amount), $order->user, $order);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An auto-renew notice could not be sent: '.$exception->getMessage());
        }
    }

    /**
     * @param  list<string>  $recipients
     * @param  array<string, mixed>  $data
     */
    public static function staffDigest(array $recipients, array $data): int
    {
        $sent = 0;

        foreach ($recipients as $email) {
            try {
                self::deliver($email, new StaffDigest($data));
                $sent++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $sent;
    }

    /**
     * Send a status page update to one subscriber. The unsubscribe link is
     * filled with a per person token by the caller when needed.
     */
    public static function statusUpdate(StatusSubscriber $subscriber, StatusIncident $incident, StatusIncidentUpdate $update): void
    {
        try {
            self::deliver(
                $subscriber->email,
                new StatusUpdate($incident, $update, $subscriber->unsubscribeUrl()),
                null
            );
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function loginAlert(User $user, string $ip, string $device): void
    {
        if (! $user->email) {
            return;
        }

        try {
            self::deliver($user->email, new LoginAlert($user->name, $ip, $device, now()->format('M j, Y H:i T')), $user);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A login alert email could not be sent: '.$exception->getMessage());
        }
    }

    /**
     * Send the panel login details to the customer after activation.
     */
    public static function hostingReady(HostingAccount $account, string $password, ?Order $order = null): bool
    {
        $account->loadMissing('user');
        $email = $account->user?->email ?: $account->email;

        if (! $email) {
            return false;
        }

        $loginUrl = '';

        try {
            $loginUrl = FreeNetlyClient::forAccount($account)->panelBaseUrl();
        } catch (Throwable) {
            // The email still has the dashboard link.
        }

        try {
            self::deliver($email, new HostingReady($account, $password, $loginUrl), $account->user, $order ?? $account);

            return true;
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A hosting account email could not be sent: '.$exception->getMessage());

            return false;
        }
    }

    public static function usageAlert(HostingAccount $account, int $level, float $percent): void
    {
        $account->loadMissing('user');
        $email = $account->user?->email;

        if (! $email) {
            return;
        }

        try {
            self::deliver($email, new UsageAlert($account, $level, $percent), $account->user);
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A disk usage alert email could not be sent: '.$exception->getMessage());
        }
    }

    public static function contactMessage(string $name, string $email, string $topic, string $body): void
    {
        $admin = self::adminEmail();

        if ($admin === '') {
            return;
        }

        try {
            self::deliver($admin, new ContactMessage($name, $email, $topic, $body));
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A contact message could not be sent: '.$exception->getMessage());
        }
    }

    public static function ticketActivity(Ticket $ticket, TicketMessage $message): void
    {
        $ticket->loadMissing('user');

        try {
            if ($message->is_staff) {
                // Staff replied: notify the customer.
                $email = $ticket->user?->email;

                if ($email) {
                    $replyTo = InboundEmail::enabled() ? InboundEmail::replyAddress($ticket) : null;
                    self::deliver($email, new TicketActivity($ticket, $message, true, $replyTo), $ticket->user, $ticket);
                }

                return;
            }

            // Customer wrote: notify the admin.
            $admin = self::adminEmail();

            if ($admin !== '') {
                self::deliver($admin, new TicketActivity($ticket, $message, false), null, $ticket);
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A ticket email could not be sent: '.$exception->getMessage());
        }
    }
}
