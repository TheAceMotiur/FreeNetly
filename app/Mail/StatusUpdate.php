<?php

namespace App\Mail;

use App\Models\StatusIncident;
use App\Models\StatusIncidentUpdate;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class StatusUpdate extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public StatusIncident $incident,
        public StatusIncidentUpdate $update,
        public ?string $unsubscribeUrl = null,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.$this->update->statusLabel().'] '.$this->incident->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.status-update');
    }
}
