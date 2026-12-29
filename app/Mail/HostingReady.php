<?php

namespace App\Mail;

use App\Models\HostingAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class HostingReady extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public HostingAccount $account,
        public string $password,
        public string $loginUrl = '',
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your hosting account is ready');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.hosting-ready');
    }
}
