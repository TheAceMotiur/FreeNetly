<?php

namespace App\Support;

use App\Mail\AbandonedCart;
use App\Mail\AdminLoginCode;
use App\Mail\AutoRenewNotice;
use App\Mail\ContactMessage;
use App\Mail\HostingReady;
use App\Mail\InvoicePaid;
use App\Mail\InvoiceReminder;
use App\Mail\LoginAlert;
use App\Mail\OrderPlaced;
use App\Mail\ReferralReward;
use App\Mail\RefundUpdate;
use App\Mail\RenewalReminder;
use App\Mail\StaffDigest;
use App\Mail\StatusUpdate;
use App\Mail\TicketActivity;
use App\Mail\UsageAlert;
use App\Models\EmailTemplate;
use Illuminate\Mail\Mailable;
use Throwable;

/**
 * Lets staff change the subject and text of system emails from the admin
 * panel. Placeholders like {customer_name} are filled in when the mail goes out.
 */
class EmailTemplates
{
    /**
     * Editable system emails. Keys are the mailable class names.
     *
     * @var array<string, string>
     */
    public const LIST = [
        'OrderPlaced' => 'New order (customer and staff)',
        'InvoicePaid' => 'Paid invoice',
        'InvoiceReminder' => 'Invoice reminder and overdue notice',
        'TicketActivity' => 'Ticket reply',
        'AbandonedCart' => 'Saved cart reminder',
        'AdminLoginCode' => 'Staff login code',
        'LoginAlert' => 'New login alert',
        'AutoRenewNotice' => 'Auto-renew notice before a charge',
        'ReferralReward' => 'Referral credit reward',
        'RefundUpdate' => 'Refund or cancel request update',
        'RenewalReminder' => 'Renewal reminder',
        'UsageAlert' => 'Disk usage alert',
        'HostingReady' => 'Hosting account details after activation',
        'ContactMessage' => 'Contact form message',
        'StaffDigest' => 'Daily staff digest',
        'StatusUpdate' => 'Status page incident update',
    ];

    /**
     * @var array<string, string>
     */
    private const COMMON = [
        '{site_name}' => 'Your business name',
        '{site_url}' => 'Address of this site',
        '{customer_name}' => 'Customer name',
        '{customer_email}' => 'Customer email',
        '{link}' => 'Link to the page about this email',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    private const EXTRA = [
        'OrderPlaced' => ['{order_id}' => 'Order number', '{item_name}' => 'Item name', '{order_amount}' => 'Order amount in USD', '{order_domain}' => 'Domain or service name', '{order_type}' => 'Order type (hosting, domain, addon)', '{order_status}' => 'Order status', '{invoice_number}' => 'Invoice number or dash', '{is_admin}' => 'Yes for the staff copy'],
        'InvoicePaid' => ['{invoice_number}' => 'Invoice number', '{invoice_total}' => 'Invoice total in USD', '{invoice_status}' => 'Invoice status', '{paid_date}' => 'Date the invoice was paid', '{items}' => 'List of items on the invoice'],
        'InvoiceReminder' => ['{invoice_number}' => 'Invoice number', '{invoice_total}' => 'Invoice total in USD', '{invoice_status}' => 'Invoice status', '{due_date}' => 'Due date', '{days_overdue}' => 'Days past the due date (0 for a reminder)', '{suspended}' => 'Yes or No, is the service suspended'],
        'TicketActivity' => ['{ticket_id}' => 'Ticket number', '{ticket_subject}' => 'Ticket subject', '{ticket_status}' => 'Ticket status', '{message_body}' => 'Text of the new reply', '{reply_author}' => 'Who wrote the reply'],
        'AbandonedCart' => ['{restore_url}' => 'Link that restores the saved cart', '{promo_url}' => 'Link to promo offers', '{had_promo}' => 'Yes or No, did the cart have a promo code'],
        'AdminLoginCode' => ['{code}' => 'The 6-digit login code'],
        'LoginAlert' => ['{ip}' => 'IP address of the login', '{device}' => 'Browser or device', '{when}' => 'Date and time of the login'],
        'AutoRenewNotice' => ['{item_name}' => 'Service name', '{order_domain}' => 'Domain or service name', '{amount}' => 'Amount in USD', '{renews_at}' => 'Charge date'],
        'ReferralReward' => ['{amount}' => 'Credit amount in USD', '{friend_name}' => 'Name of the friend', '{balance}' => 'New account credit balance'],
        'RefundUpdate' => ['{refund_type}' => 'Refund request or Cancel request', '{refund_status}' => 'Request status', '{refund_amount}' => 'Amount in USD', '{admin_note}' => 'Message from staff, or None', '{invoice_number}' => 'Invoice number, or None'],
        'RenewalReminder' => ['{days}' => 'Days until expiry', '{domain_list}' => 'List of expiring domains', '{order_list}' => 'List of expiring services'],
        'UsageAlert' => ['{account_domain}' => 'Hosting account domain', '{usage_level}' => 'Alert level: 80 or 90', '{usage_percent}' => 'Disk use in percent', '{disk_used}' => 'Disk used', '{disk_limit}' => 'Disk limit'],
        'HostingReady' => ['{account_domain}' => 'Hosting account domain', '{account_username}' => 'Panel username', '{account_password}' => 'Panel password', '{panel_url}' => 'Address of the control panel, or empty'],
        'ContactMessage' => ['{sender_name}' => 'Name in the contact form', '{sender_email}' => 'Email in the contact form', '{topic}' => 'Topic', '{message_body}' => 'Contact message text'],
        'StaffDigest' => ['{date}' => 'Date of the email', '{ticket_count}' => 'New tickets', '{order_count}' => 'New paid orders', '{refund_count}' => 'Open refund requests', '{transfer_count}' => 'Open domain transfers'],
        'StatusUpdate' => ['{incident_title}' => 'Incident title', '{incident_severity}' => 'Severity label', '{incident_status}' => 'Current incident status', '{update_status}' => 'Status of this update', '{update_body}' => 'Text of this update', '{incident_link}' => 'Link to the status page', '{unsubscribe_url}' => 'Link to stop incident emails'],
    ];

    /**
     * @return array<string, string>
     */
    public static function placeholders(string $key): array
    {
        return array_merge(self::COMMON, self::EXTRA[$key] ?? []);
    }

    /**
     * Use a saved template on the mailable, when one is active.
     */
    public static function apply(Mailable $mailable): void
    {
        $key = class_basename($mailable);

        if (! array_key_exists($key, self::LIST)) {
            return;
        }

        try {
            $template = EmailTemplate::where('key', $key)->where('is_active', true)->first();

            if (! $template) {
                return;
            }

            $subject = trim((string) $template->subject);
            $body = trim((string) $template->body);

            if ($subject === '' && $body === '') {
                return;
            }

            $vars = self::vars($mailable);

            if ($subject !== '') {
                $mailable->subject(self::replace($subject, $vars, false));
            }

            if ($body !== '') {
                $mailable->html(self::replace($body, $vars, true));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  array<string, string>  $vars
     */
    private static function replace(string $text, array $vars, bool $html): string
    {
        $map = [];

        foreach ($vars as $name => $value) {
            $value = (string) $value;
            $map['{'.$name.'}'] = $html ? nl2br(e($value)) : trim(strip_tags($value));
        }

        return strtr($text, $map);
    }

    /**
     * @return array<string, string>
     */
    private static function vars(Mailable $mailable): array
    {
        $business = Tax::business();
        $vars = [
            'site_name' => $business['name'],
            'site_url' => url('/'),
            'customer_name' => 'there',
            'customer_email' => '',
            'link' => route('dashboard'),
        ];

        if ($mailable instanceof InvoicePaid) {
            $invoice = $mailable->invoice;
            $invoice->loadMissing(['user', 'orders']);

            return array_merge($vars, [
                'customer_name' => $invoice->user->name ?? 'there',
                'customer_email' => $invoice->user->email ?? '',
                'invoice_number' => $invoice->number,
                'invoice_total' => number_format((float) $invoice->amount, 2),
                'invoice_status' => $invoice->statusLabel(),
                'paid_date' => $invoice->paid_at?->format('M j, Y') ?? now()->format('M j, Y'),
                'items' => $invoice->orders->map(fn ($order) => $order->item_name.' — $'.number_format((float) $order->amount, 2))->implode("\n"),
                'link' => route('invoices.index'),
            ]);
        }

        if ($mailable instanceof InvoiceReminder) {
            $invoice = $mailable->invoice;
            $invoice->loadMissing('user');

            return array_merge($vars, [
                'customer_name' => $invoice->user->name ?? 'there',
                'customer_email' => $invoice->user->email ?? '',
                'invoice_number' => $invoice->number,
                'invoice_total' => number_format((float) $invoice->amount, 2),
                'invoice_status' => $invoice->statusLabel(),
                'due_date' => $invoice->due_date?->format('M j, Y') ?? '—',
                'days_overdue' => (string) $mailable->daysOverdue,
                'suspended' => $mailable->suspended ? 'Yes' : 'No',
                'link' => route('invoices.show', $invoice),
            ]);
        }

        if ($mailable instanceof OrderPlaced) {
            $order = $mailable->order;
            $order->loadMissing('user');
            $invoice = $mailable->invoice;

            return array_merge($vars, [
                'customer_name' => $order->user->name ?? 'there',
                'customer_email' => $order->user->email ?? '',
                'order_id' => (string) $order->id,
                'item_name' => $order->item_name,
                'order_amount' => number_format((float) $order->amount, 2),
                'order_domain' => $order->domain ?: '—',
                'order_type' => $order->type,
                'order_status' => $order->statusLabel(),
                'invoice_number' => $invoice?->number ?? '—',
                'is_admin' => $mailable->admin ? 'Yes' : 'No',
                'link' => $mailable->admin ? route('admin.orders.index') : route('dashboard'),
            ]);
        }

        if ($mailable instanceof TicketActivity) {
            $ticket = $mailable->ticket;
            $ticket->loadMissing('user');
            $message = $mailable->ticketMessage;

            return array_merge($vars, [
                'customer_name' => $ticket->user->name ?? 'there',
                'customer_email' => $ticket->user->email ?? '',
                'ticket_id' => (string) $ticket->id,
                'ticket_subject' => $ticket->subject,
                'ticket_status' => $ticket->statusLabel(),
                'message_body' => $message->body,
                'reply_author' => $message->is_staff ? 'FreeNetly Support' : ($ticket->user->name ?? 'the customer'),
                'link' => $mailable->toCustomer ? route('tickets.show', $ticket) : route('admin.tickets.show', $ticket),
            ]);
        }

        if ($mailable instanceof AbandonedCart) {
            return array_merge($vars, [
                'restore_url' => $mailable->restoreUrl,
                'promo_url' => $mailable->promoUrl,
                'had_promo' => $mailable->hadPromo ? 'Yes' : 'No',
                'link' => $mailable->restoreUrl,
            ]);
        }

        if ($mailable instanceof AdminLoginCode) {
            return array_merge($vars, [
                'customer_name' => $mailable->name,
                'code' => $mailable->code,
                'link' => url('/admin'),
            ]);
        }

        if ($mailable instanceof LoginAlert) {
            return array_merge($vars, [
                'customer_name' => $mailable->name,
                'ip' => $mailable->ip,
                'device' => $mailable->device,
                'when' => $mailable->when,
                'link' => route('profile.edit'),
            ]);
        }

        if ($mailable instanceof AutoRenewNotice) {
            $order = $mailable->order;
            $order->loadMissing('user');

            return array_merge($vars, [
                'customer_name' => $order->user->name ?? 'there',
                'customer_email' => $order->user->email ?? '',
                'item_name' => $order->item_name,
                'order_domain' => $order->domain ?: '—',
                'amount' => number_format($mailable->amount, 2),
                'renews_at' => $order->renews_at?->format('M j, Y') ?? 'soon',
                'link' => route('dashboard'),
            ]);
        }

        if ($mailable instanceof ReferralReward) {
            $referrer = $mailable->referrer;

            return array_merge($vars, [
                'customer_name' => $referrer->name,
                'customer_email' => $referrer->email,
                'amount' => number_format($mailable->amount, 2),
                'friend_name' => $mailable->friendName,
                'balance' => number_format($mailable->balance, 2),
                'link' => route('dashboard'),
            ]);
        }

        if ($mailable instanceof RefundUpdate) {
            $refund = $mailable->refundRequest;
            $refund->loadMissing(['user', 'invoice', 'order']);
            $amount = (float) ($refund->amount ?? $refund->invoice?->amount ?? $refund->order?->amount ?? 0);

            return array_merge($vars, [
                'customer_name' => $refund->user->name ?? 'there',
                'customer_email' => $refund->user->email ?? '',
                'refund_type' => $refund->type === 'cancel' ? 'Cancel request' : 'Refund request',
                'refund_status' => $refund->statusLabel(),
                'refund_amount' => number_format($amount, 2),
                'admin_note' => $refund->admin_note ?: 'None',
                'invoice_number' => $refund->invoice?->number ?? 'None',
                'link' => $refund->invoice ? route('invoices.show', $refund->invoice) : route('dashboard'),
            ]);
        }

        if ($mailable instanceof RenewalReminder) {
            return array_merge($vars, [
                'customer_name' => $mailable->recipientName,
                'days' => (string) $mailable->days,
                'domain_list' => collect($mailable->domains)
                    ->map(fn ($domain) => $domain->name.' (expires '.($domain->expires_at?->format('M j, Y') ?? 'soon').')')
                    ->implode("\n"),
                'order_list' => collect($mailable->orders)
                    ->map(fn ($order) => $order->item_name.' (renews '.($order->renews_at?->format('M j, Y') ?? 'soon').')')
                    ->implode("\n"),
                'link' => route('dashboard'),
            ]);
        }

        if ($mailable instanceof UsageAlert) {
            $account = $mailable->account;
            $account->loadMissing('user');

            return array_merge($vars, [
                'customer_name' => $account->user->name ?? 'there',
                'customer_email' => $account->user->email ?? '',
                'account_domain' => $account->domain,
                'usage_level' => (string) $mailable->level,
                'usage_percent' => number_format($mailable->percent, 1),
                'disk_used' => (string) $account->disk_used,
                'disk_limit' => (string) $account->disk_limit,
                'link' => route('dashboard'),
            ]);
        }

        if ($mailable instanceof HostingReady) {
            $account = $mailable->account;
            $account->loadMissing('user');

            return array_merge($vars, [
                'customer_name' => $account->user->name ?? 'there',
                'customer_email' => $account->user->email ?? '',
                'account_domain' => $account->domain,
                'account_username' => $account->username,
                'account_password' => $mailable->password,
                'panel_url' => $mailable->loginUrl,
                'link' => route('dashboard'),
            ]);
        }

        if ($mailable instanceof ContactMessage) {
            return array_merge($vars, [
                'customer_name' => $mailable->senderName,
                'customer_email' => $mailable->senderEmail,
                'sender_name' => $mailable->senderName,
                'sender_email' => $mailable->senderEmail,
                'topic' => $mailable->topic,
                'message_body' => $mailable->bodyText,
                'link' => route('admin.dashboard'),
            ]);
        }

        if ($mailable instanceof StaffDigest) {
            $data = $mailable->data;

            return array_merge($vars, [
                'date' => now()->format('M j, Y'),
                'ticket_count' => (string) count($data['tickets'] ?? []),
                'order_count' => (string) count($data['orders'] ?? []),
                'refund_count' => (string) count($data['refunds'] ?? []),
                'transfer_count' => (string) count($data['transfers'] ?? []),
                'link' => route('admin.dashboard'),
            ]);
        }

        if ($mailable instanceof StatusUpdate) {
            $incident = $mailable->incident;

            return array_merge($vars, [
                'incident_title' => $incident->title,
                'incident_severity' => $incident->severityLabel(),
                'incident_status' => $incident->statusLabel(),
                'update_status' => $mailable->update->statusLabel(),
                'update_body' => $mailable->update->body,
                'incident_link' => route('status.index'),
                'unsubscribe_url' => $mailable->unsubscribeUrl ?? route('status.index'),
                'link' => route('status.index'),
            ]);
        }

        return $vars;
    }
}
