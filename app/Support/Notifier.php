<?php

namespace App\Support;

use App\Mail\AbandonedCart;
use App\Mail\ContactMessage;
use App\Mail\InvoicePaid;
use App\Mail\InvoiceReminder;
use App\Mail\LoginAlert;
use App\Mail\OrderPlaced;
use App\Mail\ReferralReward as ReferralRewardMail;
use App\Mail\RenewalReminder;
use App\Mail\TicketActivity;
use App\Mail\UsageAlert;
use App\Models\Coupon;
use App\Models\HostingAccount;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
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
                $mail->to($admin)->subject('OneNetly alert: '.$key);
            });
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    public static function orderPlaced(Order $order, ?Invoice $invoice = null): void
    {
        try {
            if ($order->user?->email) {
                Mail::to($order->user->email)->send(new OrderPlaced($order, $invoice, false));
            }

            $admin = self::adminEmail();

            if ($admin !== '') {
                Mail::to($admin)->send(new OrderPlaced($order, $invoice, true));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An order email could not be sent: '.$exception->getMessage());
        }
    }

    public static function invoicePaid(Invoice $invoice): void
    {
        try {
            $email = $invoice->user?->email;

            if ($email) {
                Mail::to($email)->send(new InvoicePaid($invoice));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A paid invoice email could not be sent: '.$exception->getMessage());
        }
    }

    public static function invoiceReminder(Invoice $invoice): void
    {
        try {
            $email = $invoice->user?->email;

            if ($email) {
                Mail::to($email)->send(new InvoiceReminder($invoice));
            }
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
        try {
            $invoice->loadMissing(['user', 'orders']);
            $email = $invoice->user?->email;

            if ($email) {
                Mail::to($email)->send(new InvoiceReminder($invoice, $stage, $suspended));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An overdue invoice email could not be sent: '.$exception->getMessage());
        }
    }

    public static function renewalReminder(string $recipientName, string $email, $domains, $orders, int $days = 14): void
    {
        try {
            Mail::to($email)->send(new RenewalReminder($recipientName, $domains, $orders, $days));
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A renewal reminder could not be sent: '.$exception->getMessage());
        }
    }

    public static function abandonedCart(string $email, string $restoreUrl, string $promoUrl, bool $hadPromo): void
    {
        try {
            Mail::to($email)->send(new AbandonedCart($restoreUrl, $promoUrl, $hadPromo));
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'An abandoned cart email could not be sent: '.$exception->getMessage());
        }
    }

    public static function referralReward(User $referrer, Coupon $coupon, User $friend): void
    {
        try {
            if ($referrer->email) {
                Mail::to($referrer->email)->send(new ReferralRewardMail($referrer, $coupon, $friend->name));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A referral reward email could not be sent: '.$exception->getMessage());
        }
    }

    public static function loginAlert(User $user, string $ip, string $device): void
    {
        try {
            if ($user->email) {
                Mail::to($user->email)->send(new LoginAlert($user->name, $ip, $device, now()->format('M j, Y H:i T')));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A login alert email could not be sent: '.$exception->getMessage());
        }
    }

    public static function usageAlert(HostingAccount $account, int $level, float $percent): void
    {
        try {
            $account->loadMissing('user');
            $email = $account->user?->email;

            if ($email) {
                Mail::to($email)->send(new UsageAlert($account, $level, $percent));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A disk usage alert email could not be sent: '.$exception->getMessage());
        }
    }

    public static function contactMessage(string $name, string $email, string $topic, string $body): void
    {
        try {
            $admin = self::adminEmail();

            if ($admin !== '') {
                Mail::to($admin)->send(new ContactMessage($name, $email, $topic, $body));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A contact message could not be sent: '.$exception->getMessage());
        }
    }

    public static function ticketActivity(Ticket $ticket, TicketMessage $message): void
    {
        try {
            $admin = self::adminEmail();

            if ($message->is_staff) {
                // Staff replied: notify the customer.
                $email = $ticket->user?->email;

                if ($email) {
                    Mail::to($email)->send(new TicketActivity($ticket, $message, true));
                }

                return;
            }

            // Customer wrote: notify the admin.
            if ($admin !== '') {
                Mail::to($admin)->send(new TicketActivity($ticket, $message, false));
            }
        } catch (Throwable $exception) {
            report($exception);
            self::adminAlert('mail', 'A ticket email could not be sent: '.$exception->getMessage());
        }
    }
}
