<?php

namespace App\Mail;

use App\Models\Coupon;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ReferralReward extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $referrer,
        public Coupon $coupon,
        public string $friendName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'You earned a referral reward');
    }

    public function content(): Content
    {
        return new Content(view: 'mail.referral-reward');
    }
}
