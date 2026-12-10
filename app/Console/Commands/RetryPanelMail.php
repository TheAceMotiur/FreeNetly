<?php

namespace App\Console\Commands;

use App\Models\PanelEvent;
use App\Services\PanelMailer;
use Illuminate\Console\Command;

/**
 * The panel's own mail can fail when the mail server is down. Each failed
 * note is kept with its text, and this command tries it again up to three
 * times.
 */
class RetryPanelMail extends Command
{
    protected $signature = 'panel:mail-retry';

    protected $description = 'Send the panel notes that failed before, up to three tries';

    public function handle(PanelMailer $mailer): int
    {
        $events = PanelEvent::query()
            ->where('kind', 'mail')
            ->where('status', 'failed')
            ->latest('id')
            ->limit(50)
            ->get();

        $sent = 0;

        foreach ($events as $event) {
            $meta = $event->meta ?? [];
            $tries = (int) ($meta['tries'] ?? 0);
            $to = (string) ($meta['to'] ?? '');

            if ($to === '' || $tries >= 3) {
                continue;
            }

            $ok = $mailer->sendTo(
                $to,
                (string) ($meta['subject'] ?? 'A note from the panel'),
                (string) ($meta['body'] ?? ''),
                null,
                false,
            );

            $meta['tries'] = $tries + 1;
            $meta['last_try_at'] = now()->toIso8601String();

            $event->forceFill([
                'status' => $ok ? 'ok' : 'failed',
                'meta' => $meta,
            ])->save();

            $sent += $ok ? 1 : 0;
        }

        $this->info($sent.' note(s) went out again of '.$events->count().' failed note(s).');

        return self::SUCCESS;
    }
}
