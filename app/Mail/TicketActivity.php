<?php

namespace App\Mail;

use App\Models\Ticket;
use App\Models\TicketMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class TicketActivity extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  bool  $toCustomer  true when this mail goes to the customer (a staff reply), false when it goes to the admin.
     */
    public function __construct(
        public Ticket $ticket,
        public TicketMessage $ticketMessage,
        public bool $toCustomer = false,
        public ?string $replyToAddress = null,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->toCustomer
            ? 'Support replied to ticket #'.$this->ticket->id.' — '.$this->ticket->subject
            : 'Ticket #'.$this->ticket->id.' from '.($this->ticket->user->name ?? 'a customer').' — '.$this->ticket->subject;

        return new Envelope(
            subject: $subject,
            replyTo: $this->toCustomer && $this->replyToAddress ? [$this->replyToAddress] : [],
        );
    }

    public function content(): Content
    {
        return new Content(view: 'mail.ticket');
    }
}
