<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\PanelEvents;
use App\Services\PanelMailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * One note from the panel, sent by a queue worker. A failure is tried again.
 * After the last try the note is kept, so php artisan panel:mail-retry can
 * send it when the mail server is back.
 */
class SendPanelMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [60, 300];

    public function __construct(
        public string $to,
        public string $subject,
        public string $body,
        public ?int $userId = null,
    ) {}

    public function handle(PanelMailer $mailer): void
    {
        if (! $mailer->sendTo($this->to, $this->subject, $this->body, $this->user(), recordFailure: false)) {
            throw new RuntimeException('The panel could not send a note to '.$this->to.'.');
        }
    }

    public function failed(?Throwable $exception): void
    {
        $reason = $exception instanceof Throwable ? $exception->getMessage() : 'The panel note did not go out.';

        app(PanelEvents::class)->record('mail', 'failed', Str::limit($reason, 500, ''), [
            'to' => $this->to,
            'subject' => $this->subject,
            'body' => $this->body,
            'tries' => $this->tries,
        ]);
    }

    private function user(): ?User
    {
        return $this->userId === null ? null : User::query()->find($this->userId);
    }
}
