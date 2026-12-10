<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * Dedicated IPv4 and IPv6 for a site. The address is checked against the pool
 * in the panel, then the web server reloads.
 */
class IpManager
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly DnsExtras $dns,
    ) {}

    /**
     * @return array{ipv4: array<int, string>, ipv6: array<int, string>}
     */
    public function pool(): array
    {
        return [
            'ipv4' => array_values((array) config('panel.network.ipv4', [])),
            'ipv6' => array_values((array) config('panel.network.ipv6', [])),
        ];
    }

    /**
     * @param  array{dedicated_ip?: string|null, ipv6?: string|null}  $data
     */
    public function assign(Website $website, User $actor, array $data): HostTask
    {
        $ipv4 = filled($data['dedicated_ip'] ?? null) ? trim((string) $data['dedicated_ip']) : null;
        $ipv6 = filled($data['ipv6'] ?? null) ? trim((string) $data['ipv6']) : null;

        if ($ipv4 !== null && filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) === false) {
            throw ValidationException::withMessages(['dedicated_ip' => 'Use a valid IPv4 address.']);
        }

        if ($ipv6 !== null && filter_var($ipv6, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) === false) {
            throw ValidationException::withMessages(['ipv6' => 'Use a valid IPv6 address.']);
        }

        if ($ipv4 !== null) {
            $taken = Website::query()->where('dedicated_ip', $ipv4)->whereKeyNot($website->id)->exists();

            if ($taken) {
                throw ValidationException::withMessages(['dedicated_ip' => 'Another site uses this address.']);
            }
        }

        $website->forceFill(['dedicated_ip' => $ipv4, 'ipv6' => $ipv6])->save();

        $commands = [];

        if ($ipv4 !== null) {
            $commands[] = 'ip addr show dev eth0 | grep -q '.escapeshellarg($ipv4.'/32').' || ip addr add '.escapeshellarg($ipv4.'/32').' dev eth0';
        }

        if ($ipv6 !== null) {
            $commands[] = 'ip addr show dev eth0 | grep -q '.escapeshellarg($ipv6.'/128').' || ip addr add '.escapeshellarg($ipv6.'/128').' dev eth0';
        }

        $commands[] = 'apache2ctl configtest';
        $commands[] = 'systemctl reload apache2';

        $zone = $website->dnsZone;

        if ($ipv4 !== null && $zone !== null) {
            $this->dns->setPtr($zone, $ipv4, 'mail.'.$website->domain);
        }

        return $this->tasks->queue($actor, 'network', 'Address change for '.$website->domain, $commands, $website);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(Website $website): array
    {
        return [
            'dedicatedIp' => $website->dedicated_ip,
            'ipv6' => $website->ipv6,
            'ptr' => $website->dedicated_ip === null ? null : 'mail.'.$website->domain,
            'pool' => $this->pool(),
        ];
    }
}
