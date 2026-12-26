<?php

namespace App\Support;

use App\Mail\ContactMessage;
use App\Mail\InvoicePaid;
use App\Mail\InvoiceReminder;
use App\Mail\OrderPlaced;
use App\Mail\TicketActivity;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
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
        }
    }
}
