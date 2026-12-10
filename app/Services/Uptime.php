<?php

namespace App\Services;

use App\Models\SiteUptimeCheck;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * One reachability check per site. A site that does not answer makes one
 * alert and one note a day, so a long outage does not fill the inbox.
 */
class Uptime
{
    public function __construct(
        private readonly Monitor $monitor,
        private readonly PanelMailer $mail,
    ) {}

    public function check(Website $website): SiteUptimeCheck
    {
        $url = $this->url($website);
        $started = hrtime(true);
        $status = null;
        $error = null;

        try {
            $response = Http::timeout((int) config('panel.uptime.timeout', 8))
                ->withoutVerifying()
                ->get($url);

            $status = $response->status();
            $ok = $response->successful();
            $error = $ok ? null : 'HTTP '.$status;
        } catch (Throwable $exception) {
            $ok = false;
            $error = Str::limit($exception->getMessage(), 240, '');
        }

        $milliseconds = (int) round((hrtime(true) - $started) / 1_000_000);

        $check = SiteUptimeCheck::query()->create([
            'website_id' => $website->id,
            'checked_at' => now(),
            'ok' => $ok,
            'status_code' => $status,
            'response_ms' => $milliseconds,
            'error' => $error,
        ]);

        if (! $ok) {
            $this->warn($website, $error);
        }

        return $check;
    }

    /**
     * @return array{sites: int, down: int}
     */
    public function checkAll(): array
    {
        if (! (bool) config('panel.uptime.enabled', true)) {
            return ['sites' => 0, 'down' => 0];
        }

        $sites = 0;
        $down = 0;

        Website::query()
            ->with('user')
            ->chunkById(100, function ($websites) use (&$sites, &$down): void {
                foreach ($websites as $website) {
                    $check = $this->check($website);
                    $sites++;
                    $down += $check->ok ? 0 : 1;
                }
            });

        SiteUptimeCheck::query()->where('checked_at', '<', now()->subDays(30))->delete();

        return ['sites' => $sites, 'down' => $down];
    }

    /**
     * @return array{
     *     available: bool,
     *     total: int,
     *     up: int,
     *     availability: int,
     *     last: array{ok: bool, at: string|null, status: int|null, ms: int|null, error: string|null}|null
     * }
     */
    public function summary(Website $website, int $hours = 24): array
    {
        $checks = SiteUptimeCheck::query()
            ->where('website_id', $website->id)
            ->where('checked_at', '>=', now()->subHours($hours))
            ->orderByDesc('checked_at')
            ->limit(500)
            ->get();

        $last = $checks->first();
        $up = $checks->where('ok', true)->count();
        $total = $checks->count();

        return [
            'available' => $total > 0,
            'total' => $total,
            'up' => $up,
            'availability' => $total === 0 ? 0 : (int) round($up / $total * 100),
            'last' => $last === null ? null : [
                'ok' => (bool) $last->ok,
                'at' => $last->checked_at?->diffForHumans(),
                'status' => $last->status_code,
                'ms' => $last->response_ms,
                'error' => $last->error,
            ],
        ];
    }

    public function url(Website $website): string
    {
        $scheme = $website->ssl_enabled ? 'https' : 'http';
        $port = (int) $website->port;
        $default = $website->ssl_enabled ? 443 : 80;

        return $scheme.'://'.$website->domain.($port > 0 && $port !== $default ? ':'.$port : '');
    }

    private function warn(Website $website, ?string $error): void
    {
        $owner = $website->user;

        if (! $owner instanceof User) {
            return;
        }

        $alert = $this->monitor->notify(
            $owner,
            'uptime',
            $website->domain.' did not answer: '.($error ?? 'no answer').'.',
            'warning',
            $website,
        );

        if (! $alert->wasRecentlyCreated) {
            return;
        }

        $this->mail->queue($owner, $website->domain.' is down', implode("\n", [
            'Hello '.$owner->name.',',
            '',
            'The panel could not open '.$this->url($website).'.',
            'The server said: '.($error ?? 'no answer'),
            '',
            'The panel checks again in a few minutes and sends no more notes today.',
            '',
            url('/websites/'.$website->id.'/tools'),
        ]));
    }
}
