<?php

namespace App\Mail;

use App\Models\Invoice;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InvoiceReminder extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Invoice $invoice,
        public int $daysOverdue = 0,
        public bool $suspended = false,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->daysOverdue > 0
            ? 'Overdue invoice '.$this->invoice->number.' — action needed'
            : 'Payment reminder for invoice '.$this->invoice->number;

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.invoice-reminder');
    }
}
