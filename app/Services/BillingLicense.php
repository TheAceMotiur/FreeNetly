<?php

namespace App\Services;

use App\Models\PanelSetting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * The license of this panel. The FreeNetly billing app checks the license
 * and the server IP. The panel keeps the last answer, so it does not ask
 * the billing app on every page. When the billing app cannot be reached,
 * the panel works for a short grace period after the last good check.
 */
class BillingLicense
{
    private const KEY_LICENSE = 'license.key';

    private const KEY_URL = 'license.billing_url';

    private const KEY_API_KEY = 'license.api_key';

    private const KEY_STATUS = 'license.status';

    private const KEY_TRIAL = 'license.trial_started_at';

    public function required(): bool
    {
        return (bool) config('panel.license_required', true);
    }

    public function billingUrl(): string
    {
        $saved = trim((string) PanelSetting::get(self::KEY_URL, ''));

        return rtrim($saved !== '' ? $saved : (string) config('panel.billing_url', ''), '/');
    }

    public function apiKey(): string
    {
        $saved = trim((string) PanelSetting::get(self::KEY_API_KEY, ''));

        return $saved !== '' ? $saved : trim((string) config('panel.billing_api_key', ''));
    }

    public function hasApiKey(): bool
    {
        return $this->apiKey() !== '';
    }

    public function licenseKey(): string
    {
        $saved = trim((string) PanelSetting::get(self::KEY_LICENSE, ''));

        return $saved !== '' ? $saved : trim((string) config('panel.license_key', ''));
    }

    /**
     * The public IP that the billing app binds to the license.
     */
    public function serverIp(): string
    {
        $ip = trim((string) config('panel.dns_ip'));

        if ($ip !== '') {
            return $ip;
        }

        return (string) (request()->server('SERVER_ADDR') ?: '127.0.0.1');
    }

    /**
     * @return array{valid: bool, reason: ?string, plan: ?string, status: ?string, expires_at: ?string, max_ips: ?int, activated_ips: list<string>, reachable: bool, error: ?string, checked_at: ?string, last_valid_at: ?string}
     */
    public function status(): array
    {
        $default = [
            'valid' => false,
            'reason' => null,
            'plan' => null,
            'status' => null,
            'expires_at' => null,
            'max_ips' => null,
            'activated_ips' => [],
            'reachable' => true,
            'error' => null,
            'checked_at' => null,
            'last_valid_at' => null,
        ];

        $raw = PanelSetting::get(self::KEY_STATUS);
        $data = $raw ? json_decode($raw, true) : null;

        if (! is_array($data)) {
            return $default;
        }

        $data = array_merge($default, $data);
        $data['valid'] = (bool) $data['valid'];
        $data['reachable'] = (bool) $data['reachable'];
        $data['activated_ips'] = array_values((array) ($data['activated_ips'] ?? []));
        $data['max_ips'] = $data['max_ips'] === null ? null : (int) $data['max_ips'];

        return $data;
    }

    /**
     * The state for a request: may the panel be used, and if not, why.
     *
     * @return array{required: bool, allowed: bool, reason: ?string, message: ?string, warning: ?string, status: array, grace_until: ?string, trial: array}
     */
    public function state(bool $force = false): array
    {
        $state = $this->evaluate($force);
        $state['trial'] = $this->trial();

        return $state;
    }

    /**
     * The trial clock. A new install works for panel.trial_days days without
     * a license key. The start date is saved once, so an update keeps it.
     *
     * @return array{enabled: bool, active: bool, expired: bool, started_at: ?string, ends_at: ?string, ends_label: ?string, days: int, days_left: int}
     */
    public function trial(): array
    {
        $days = max(0, (int) config('panel.trial_days', 14));
        $start = $this->trialStart($days > 0);
        $trial = [
            'enabled' => $days > 0,
            'active' => false,
            'expired' => false,
            'started_at' => $start?->toIso8601String(),
            'ends_at' => null,
            'ends_label' => null,
            'days' => $days,
            'days_left' => 0,
        ];

        if ($days === 0 || $start === null) {
            return $trial;
        }

        $ends = $start->copy()->addDays($days);
        $trial['ends_at'] = $ends->toIso8601String();
        $trial['ends_label'] = $ends->toDayDateTimeString();
        $trial['active'] = $ends->isFuture();
        $trial['expired'] = ! $trial['active'];
        $trial['days_left'] = $trial['active']
            ? max(1, (int) ceil(now()->diffInSeconds($ends, false) / 86400))
            : 0;

        return $trial;
    }

    /**
     * Start the trial clock when it has not started yet. The installer runs
     * this once. With restart, the trial starts again from today.
     *
     * @return array{enabled: bool, started: bool, restarted: bool, ends_label: ?string, trial: array}
     */
    public function startTrial(bool $restart = false): array
    {
        $days = max(0, (int) config('panel.trial_days', 14));

        if ($days === 0) {
            return [
                'enabled' => false,
                'started' => false,
                'restarted' => false,
                'ends_label' => null,
                'trial' => $this->trial(),
            ];
        }

        $existing = trim((string) PanelSetting::get(self::KEY_TRIAL, ''));
        $started = $existing === '';
        $restarted = false;

        if ($started || $restart) {
            PanelSetting::put(self::KEY_TRIAL, now()->toIso8601String());
            $restarted = $restart && ! $started;
        }

        $trial = $this->trial();

        return [
            'enabled' => true,
            'started' => $started,
            'restarted' => $restarted,
            'ends_label' => $trial['ends_label'],
            'trial' => $trial,
        ];
    }

    private function trialStart(bool $create): ?Carbon
    {
        $raw = trim((string) PanelSetting::get(self::KEY_TRIAL, ''));

        if ($raw !== '') {
            try {
                return Carbon::parse($raw);
            } catch (Throwable) {
                // A bad value starts the trial again below.
            }
        }

        if (! $create) {
            return null;
        }

        $now = now();
        PanelSetting::put(self::KEY_TRIAL, $now->toIso8601String());

        return $now;
    }

    private function evaluate(bool $force = false): array
    {
        if (! $this->required()) {
            return [
                'required' => false,
                'allowed' => true,
                'reason' => null,
                'message' => null,
                'warning' => null,
                'status' => $this->status(),
                'grace_until' => null,
            ];
        }

        if ($this->licenseKey() === '') {
            $trial = $this->trial();

            if ($trial['active']) {
                $days = $trial['days_left'];

                return [
                    'required' => true,
                    'allowed' => true,
                    'reason' => null,
                    'message' => null,
                    'warning' => 'Trial: '.$days.' '.($days === 1 ? 'day' : 'days').' left. The trial ends on '.$trial['ends_label'].'. Add a license key before then.',
                    'status' => $this->status(),
                    'grace_until' => null,
                ];
            }

            return $this->result(false, $trial['expired'] ? 'trial_expired' : 'no_key', $this->status());
        }

        $status = $this->check($force);

        if (! $status['reachable']) {
            $hours = max(0, (int) config('panel.license_grace_hours', 72));
            $lastValid = $status['last_valid_at'] ? Carbon::parse($status['last_valid_at']) : null;

            if ($lastValid !== null && $hours > 0 && $lastValid->copy()->addHours($hours)->isFuture()) {
                $graceUntil = $lastValid->copy()->addHours($hours)->toDateTimeString();

                return [
                    'required' => true,
                    'allowed' => true,
                    'reason' => 'billing_unreachable',
                    'message' => null,
                    'warning' => 'The billing server cannot be reached. The panel works until '.$graceUntil.'.',
                    'status' => $status,
                    'grace_until' => $graceUntil,
                ];
            }

            return $this->result(false, 'billing_unreachable', $status);
        }

        if ($status['valid']) {
            return $this->result(true, null, $status);
        }

        return $this->result(false, $status['reason'] ?: 'invalid', $status);
    }

    public function message(?string $reason, ?array $status = null): string
    {
        return match ($reason) {
            'no_key' => 'Enter a license key to use the panel.',
            'trial_expired' => 'The '.(int) config('panel.trial_days', 14).'-day trial has ended. Enter a license key to use the panel.',
            'not_found' => 'No license has this key. Check the key and try again.',
            'revoked' => 'This license is revoked. Contact support or buy a new plan.',
            'expired' => 'This license has expired. Renew it on the billing website.',
            'inactive' => 'This license is not active. Open the License page for details.',
            'ip_not_activated' => 'This server IP is not activated on the license. Open the License page to activate it.',
            'ip_limit_reached' => 'The license has no free server IP slot. Deactivate an old IP or upgrade the plan.',
            'invalid_ip' => 'The server IP address is not valid. Set PANEL_DNS_IP to the public IP of the server.',
            'billing_auth' => 'The billing server refused the API key. Check the API key on the License page.',
            'wrong_url' => 'The billing server URL is not correct. Check it on the License page.',
            'billing_unreachable' => 'The billing server cannot be reached. The panel is locked until the license can be checked.',
            default => 'The license is not active. Open the License page for details.',
        };
    }

    /**
     * Ask the billing app about the license. The answer is kept for
     * panel.license_check_minutes. A forced check asks now.
     */
    public function check(bool $force = false): array
    {
        $status = $this->status();

        if (! $force && ! $this->due($status)) {
            return $status;
        }

        $key = $this->licenseKey();

        if ($key === '') {
            return $status;
        }

        $url = $this->billingUrl();

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            return $this->unreachable($status, 'wrong_url');
        }

        try {
            $response = $this->client()->post($url.'/api/v1/licenses/validate', [
                'license_key' => $key,
                'ip' => $this->serverIp(),
            ]);
        } catch (Throwable $exception) {
            return $this->unreachable($status, $exception->getMessage());
        }

        if (in_array($response->status(), [401, 403], true)) {
            $status = array_merge($status, [
                'valid' => false,
                'reason' => 'billing_auth',
                'reachable' => true,
                'error' => 'HTTP '.$response->status(),
                'checked_at' => now()->toIso8601String(),
            ]);
            $this->saveStatus($status);

            return $status;
        }

        if (! $response->successful()) {
            return $this->unreachable($status, 'HTTP '.$response->status());
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];
        $valid = (bool) ($data['valid'] ?? false);

        $status = array_merge($status, [
            'valid' => $valid,
            'reason' => $valid ? null : ($data['reason'] ?? 'invalid'),
            'plan' => $data['plan'] ?? null,
            'status' => $data['status'] ?? null,
            'expires_at' => $data['expires_at'] ?? null,
            'max_ips' => isset($data['max_ips']) ? (int) $data['max_ips'] : null,
            'activated_ips' => array_values((array) ($data['activated_ips'] ?? [])),
            'reachable' => true,
            'error' => null,
            'checked_at' => now()->toIso8601String(),
        ]);

        if ($valid) {
            $status['last_valid_at'] = now()->toIso8601String();
        }

        $this->saveStatus($status);

        return $status;
    }

    /**
     * Save the values from the License page and activate the key on this
     * server IP.
     *
     * @return array{ok: bool, message: string}
     */
    public function activate(string $key, string $billingUrl, string $apiKey): array
    {
        $key = trim($key);
        $billingUrl = rtrim(trim($billingUrl), '/');

        PanelSetting::put(self::KEY_LICENSE, $key);
        PanelSetting::put(self::KEY_URL, $billingUrl);

        if (trim($apiKey) !== '') {
            PanelSetting::put(self::KEY_API_KEY, trim($apiKey));
        }

        if ($key === '') {
            return ['ok' => false, 'message' => $this->message('no_key')];
        }

        $url = $this->billingUrl();

        if ($url === '' || ! filter_var($url, FILTER_VALIDATE_URL)) {
            $this->unreachable($this->status(), 'wrong_url');

            return ['ok' => false, 'message' => $this->message('wrong_url')];
        }

        try {
            $response = $this->client()->post($url.'/api/v1/licenses/activate', [
                'license_key' => $key,
                'ip' => $this->serverIp(),
                'domain' => request()->getHost(),
            ]);
        } catch (Throwable $exception) {
            $this->unreachable($this->status(), $exception->getMessage());

            return ['ok' => false, 'message' => 'The billing server cannot be reached. Check the billing server URL and the network, then try again.'];
        }

        if (in_array($response->status(), [401, 403], true)) {
            $this->saveStatus(array_merge($this->status(), [
                'valid' => false,
                'reason' => 'billing_auth',
                'reachable' => true,
                'error' => 'HTTP '.$response->status(),
                'checked_at' => now()->toIso8601String(),
            ]));

            return ['ok' => false, 'message' => $this->message('billing_auth')];
        }

        $data = $response->json();
        $data = is_array($data) ? $data : [];

        if (! $response->successful() || ! ($data['activated'] ?? false)) {
            $reason = (string) ($data['reason'] ?? 'invalid');

            $this->saveStatus(array_merge($this->status(), [
                'valid' => false,
                'reason' => $reason,
                'plan' => null,
                'status' => null,
                'expires_at' => null,
                'max_ips' => null,
                'activated_ips' => [],
                'reachable' => true,
                'error' => $response->successful() ? null : 'HTTP '.$response->status(),
                'checked_at' => now()->toIso8601String(),
            ]));

            return ['ok' => false, 'message' => $this->message($reason)];
        }

        $plan = $data['plan'] ?? null;

        $this->saveStatus(array_merge($this->status(), [
            'valid' => true,
            'reason' => null,
            'plan' => $plan,
            'status' => $data['status'] ?? 'active',
            'expires_at' => $data['expires_at'] ?? null,
            'max_ips' => isset($data['max_ips']) ? (int) $data['max_ips'] : null,
            'activated_ips' => array_values((array) ($data['activated_ips'] ?? [])),
            'reachable' => true,
            'error' => null,
            'checked_at' => now()->toIso8601String(),
            'last_valid_at' => now()->toIso8601String(),
        ]));

        return [
            'ok' => true,
            'message' => 'The license is active'.($plan ? ' ('.$plan.' plan)' : '').'.',
        ];
    }

    private function result(bool $allowed, ?string $reason, array $status): array
    {
        return [
            'required' => true,
            'allowed' => $allowed,
            'reason' => $reason,
            'message' => $allowed ? null : $this->message($reason, $status),
            'warning' => null,
            'status' => $status,
            'grace_until' => null,
        ];
    }

    private function due(array $status): bool
    {
        if (empty($status['checked_at'])) {
            return true;
        }

        $minutes = max(1, (int) config('panel.license_check_minutes', 60));

        try {
            return Carbon::parse($status['checked_at'])->addMinutes($minutes)->isPast();
        } catch (Throwable) {
            return true;
        }
    }

    private function unreachable(array $status, string $error): array
    {
        $status['reachable'] = false;
        $status['error'] = $error;
        $status['checked_at'] = now()->toIso8601String();
        $this->saveStatus($status);

        return $status;
    }

    private function saveStatus(array $status): void
    {
        PanelSetting::put(self::KEY_STATUS, json_encode($status));
    }

    private function client(): PendingRequest
    {
        $request = Http::acceptJson()->timeout(8)->connectTimeout(4);
        $apiKey = $this->apiKey();

        if ($apiKey !== '') {
            $request = $request->withHeaders(['X-API-Key' => $apiKey]);
        }

        return $request;
    }
}
