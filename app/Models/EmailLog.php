<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Mail\Mailable;
use Throwable;

class EmailLog extends Model
{
    protected $fillable = [
        'user_id',
        'to_email',
        'subject',
        'mailable',
        'status',
        'error',
        'related_type',
        'related_id',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function sent(string $to, Mailable $mailable, ?User $user = null, ?Model $related = null): self
    {
        return self::record('sent', $to, $mailable, null, $user, $related);
    }

    public static function failed(string $to, Mailable $mailable, Throwable $exception, ?User $user = null, ?Model $related = null): self
    {
        return self::record('failed', $to, $mailable, $exception->getMessage(), $user, $related);
    }

    private static function record(string $status, string $to, Mailable $mailable, ?string $error, ?User $user, ?Model $related): self
    {
        $subject = null;

        try {
            // A custom subject set by the email template editor wins.
            $subject = $mailable->subject ?: ($mailable->envelope()->subject ?? null);
        } catch (Throwable) {
            // Keep going without a subject.
        }

        try {
            return self::create([
                'user_id' => $user?->id,
                'to_email' => mb_substr($to, 0, 190),
                'subject' => is_string($subject) ? mb_substr($subject, 0, 255) : null,
                'mailable' => class_basename($mailable),
                'status' => $status,
                'error' => $error !== null ? mb_substr($error, 0, 2000) : null,
                'related_type' => $related ? $related::class : null,
                'related_id' => $related?->getKey(),
            ]);
        } catch (Throwable $exception) {
            report($exception);

            return new self();
        }
    }

    /**
     * Link back to the page that sent this email, when there is one.
     */
    public function relatedUrl(): ?string
    {
        if (! $this->related_type || ! $this->related_id) {
            return null;
        }

        try {
            return match ($this->related_type) {
                Invoice::class => route('invoices.show', $this->related_id),
                Ticket::class => route('admin.tickets.show', $this->related_id),
                Order::class => route('admin.orders.index', ['q' => (string) $this->related_id]),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    public function relatedLabel(): ?string
    {
        return match ($this->related_type) {
            Invoice::class => 'Invoice',
            Ticket::class => 'Ticket',
            Order::class => 'Order',
            default => null,
        };
    }
}
