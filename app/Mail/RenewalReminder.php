<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RenewalReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public $domains,
        public $orders,
        public int $days = 14,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your FreeNetly services expire soon');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.renewal-reminder');
    }
}
