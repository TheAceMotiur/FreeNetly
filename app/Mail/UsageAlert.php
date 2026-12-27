<?php

namespace App\Mail;

use App\Models\HostingAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class UsageAlert extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public HostingAccount $account,
        public int $level,
        public float $percent,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your hosting disk space is almost full ('.$this->level.'%)');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.usage-alert');
    }
}
