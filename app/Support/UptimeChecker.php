<?php

namespace App\Support;

use App\Models\Monitor;
use App\Models\StatusComponent;
use App\Models\StatusIncident;
use App\Models\StatusIncidentUpdate;
use App\Models\StatusSubscriber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Checks monitor URLs and feeds the status page: two failures in a row open
 * an incident and email subscribers. A working check resolves it again.
 */
class UptimeChecker
{
    public const FAILURE_THRESHOLD = 2;

    /**
     * Check all active monitors.
     *
     * @return array{checked: int, up: int, down: int, opened: int, resolved: int}
     */
    public function runAll(): array
    {
        $totals = ['checked' => 0, 'up' => 0, 'down' => 0, 'opened' => 0, 'resolved' => 0];

        foreach (Monitor::where('is_active', true)->orderBy('id')->get() as $monitor) {
            try {
                $result = $this->run($monitor);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            $totals['checked']++;
            $totals[$result['ok'] ? 'up' : 'down']++;

            if ($result['opened']) {
                $totals['opened']++;
            }

            if ($result['resolved']) {
                $totals['resolved']++;
            }
        }

        return $totals;
    }

    /**
     * @return array{ok: bool, status: int|null, ms: int|null, error: string|null}
     */
    public function probe(Monitor $monitor): array
    {
        $start = microtime(true);

        try {
            $response = Http::timeout(10)
                ->connectTimeout(5)
                ->withHeaders(['User-Agent' => 'FreeNetly Uptime Monitor'])
                ->get($monitor->url);

            $ms = (int) round((microtime(true) - $start) * 1000);
            $status = $response->status();
            $ok = $status >= 200 && $status < 400;

            return [
                'ok' => $ok,
                'status' => $status,
                'ms' => $ms,
                'error' => $ok ? null : 'HTTP '.$status,
            ];
        } catch (Throwable $exception) {
            return [
                'ok' => false,
                'status' => null,
                'ms' => null,
                'error' => $exception->getMessage(),
            ];
        }
    }

    /**
     * Check one monitor and update its state, incident and the status page.
     *
     * @return array{ok: bool, opened: bool, resolved: bool}
     */
    public function run(Monitor $monitor): array
    {
        $result = $this->probe($monitor);
        $now = now();

        $monitor->forceFill([
            'last_checked_at' => $now,
            'last_status_code' => $result['status'],
            'last_response_ms' => $result['ms'],
            'last_error' => $result['error'] ? Str::limit($result['error'], 240) : null,
        ]);

        if ($result['ok']) {
            $monitor->forceFill(['status' => 'up', 'consecutive_failures' => 0]);
            $resolved = false;

            if ($monitor->incident_id) {
                $incident = StatusIncident::find($monitor->incident_id);

                if ($incident && ! $incident->isResolved()) {
                    $update = $incident->updates()->create([
                        'status' => 'resolved',
                        'body' => $monitor->name.' is back up. Our automatic check works again.',
                    ]);

                    $incident->update(['status' => 'resolved', 'resolved_at' => $now]);
                    $this->restoreComponent($monitor);
                    $this->notifySubscribers($incident, $update);
                    $resolved = true;
                }

                $monitor->incident_id = null;
            }

            $monitor->save();

            return ['ok' => true, 'opened' => false, 'resolved' => $resolved];
        }

        $failures = (int) $monitor->consecutive_failures + 1;
        $monitor->forceFill(['status' => 'down', 'consecutive_failures' => $failures]);
        $opened = false;

        if ($failures >= self::FAILURE_THRESHOLD && $monitor->incident_id === null) {
            $reason = $result['error'] ?: 'no answer';
            $components = $monitor->component_id ? [(int) $monitor->component_id] : [];

            $incident = StatusIncident::create([
                'title' => $monitor->name.' is down',
                'body' => 'Our automatic check for '.$monitor->url.' failed: '.$reason.'. We are looking into it.',
                'severity' => 'major',
                'status' => 'investigating',
                'components' => $components,
                'started_at' => $now,
            ]);

            $update = $incident->updates()->create([
                'status' => 'investigating',
                'body' => $incident->body,
            ]);

            $monitor->incident_id = $incident->id;

            if ($monitor->component_id) {
                StatusComponent::whereKey($monitor->component_id)->update(['status' => 'outage']);
            }

            $this->notifySubscribers($incident, $update);

            Notifier::adminAlert(
                'monitor-down-'.$monitor->id,
                'Uptime monitor "'.$monitor->name.'" is down. '.$monitor->url.' failed: '.$reason
                .'. Open: '.route('admin.monitors.index')
            );

            $opened = true;
        }

        $monitor->save();

        return ['ok' => false, 'opened' => $opened, 'resolved' => false];
    }

    private function restoreComponent(Monitor $monitor): void
    {
        if (! $monitor->component_id) {
            return;
        }

        $otherDown = Monitor::where('component_id', $monitor->component_id)
            ->where('id', '!=', $monitor->id)
            ->where('status', 'down')
            ->exists();

        if (! $otherDown) {
            StatusComponent::whereKey($monitor->component_id)->update(['status' => 'operational']);
        }
    }

    private function notifySubscribers(StatusIncident $incident, StatusIncidentUpdate $update): void
    {
        foreach (StatusSubscriber::query()->orderBy('id')->get() as $subscriber) {
            try {
                Notifier::statusUpdate($subscriber, $incident, $update);
            } catch (Throwable) {
                // Keep going: one bad address must not stop the rest.
            }
        }
    }
}
