<?php

namespace App\Mail;

use App\Models\Invoice;
use App\Models\Order;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OrderPlaced extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Order $order,
        public ?Invoice $invoice = null,
        public bool $admin = false,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->admin
            ? 'New order #'.$this->order->id.' from '.($this->order->user->name ?? 'a customer')
            : 'Order #'.$this->order->id.' received — '.$this->order->item_name;

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.order-placed');
    }
}
