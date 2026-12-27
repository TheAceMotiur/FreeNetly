<?php

namespace App\Mail;

use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AutoRenewNotice extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public float $amount,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Auto-renew: we will charge $'.number_format($this->amount, 2).' on '.($this->order->renews_at?->format('M j, Y') ?? 'soon'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.auto-renew-notice');
    }
}
