<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class LoginAlert extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $name,
        public string $ip,
        public string $device,
        public string $when,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'New login to your FreeNetly account');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.login-alert');
    }
}
