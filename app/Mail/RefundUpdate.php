<?php

namespace App\Mail;

use App\Models\RefundRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RefundUpdate extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public RefundRequest $refundRequest) {}

    public function envelope(): Envelope
    {
        $what = $this->refundRequest->type === 'cancel' ? 'Your cancel request' : 'Your refund request';
        $state = $this->refundRequest->status === 'approved' ? 'is approved' : 'was declined';

        return new Envelope(subject: $what.' '.$state);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.refund-update');
    }
}
