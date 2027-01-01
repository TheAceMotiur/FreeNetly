<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StaffDigest extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array{tickets: mixed, orders: mixed, stuck: mixed, refunds: mixed, transfers: mixed, since: \Illuminate\Support\Carbon, until: \Illuminate\Support\Carbon}  $data
     */
    public function __construct(public array $data) {}

    public function envelope(): Envelope
    {
        $parts = [];

        if (count($this->data['tickets']) > 0) {
            $parts[] = count($this->data['tickets']).' new ticket(s)';
        }

        if (count($this->data['orders']) > 0) {
            $parts[] = count($this->data['orders']).' paid order(s)';
        }

        if (count($this->data['stuck']) > 0) {
            $parts[] = count($this->data['stuck']).' stuck payment(s)';
        }

        if (count($this->data['refunds']) > 0) {
            $parts[] = count($this->data['refunds']).' refund request(s)';
        }

        $summary = $parts !== [] ? implode(', ', $parts) : 'all clear';

        return new Envelope(subject: 'FreeNetly daily staff digest: '.$summary);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.staff-digest');
    }
}
