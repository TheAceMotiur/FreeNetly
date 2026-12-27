<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class StatusSubscriber extends Model
{
    protected $fillable = [
        'email',
        'token',
    ];

    protected static function booted(): void
    {
        static::creating(function (StatusSubscriber $subscriber) {
            if (blank($subscriber->token)) {
                $subscriber->token = Str::random(48);
            }
        });
    }

    public function unsubscribeUrl(): string
    {
        return route('status.unsubscribe', $this->token);
    }
}
