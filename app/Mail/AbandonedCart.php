<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AbandonedCart extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $restoreUrl,
        public string $promoUrl,
        public bool $hadPromo,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your FreeNetly cart is saved');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.abandoned-cart');
    }
}
