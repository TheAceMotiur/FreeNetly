<?php

namespace App\Services;

use App\Models\Website;
use RuntimeException;

/**
 * Read-only network checks for a domain name or IP address.
 */
class NetworkTools
{
    public const ACTIONS = [
        'dns' => 'DNS lookup',
        'ping' => 'Ping',
        'trace' => 'Traceroute',
    ];

    public function __construct(private readonly PanelHelper $helper) {}

    public static function validHost(string $host): bool
    {
        $host = trim($host);

        if ($host === '' || strlen($host) > 253) {
            return false;
        }

        return filter_var($host, FILTER_VALIDATE_IP) !== false
            || preg_match(Website::DOMAIN_REGEX, $host) === 1;
    }

    /**
     * @throws RuntimeException
     */
    public function run(string $action, string $host): string
    {
        $host = strtolower(trim($host));

        if (! self::validHost($host)) {
            throw new RuntimeException('Use a domain name or an IP address.');
        }

        return match ($action) {
            'dns' => $this->helper->run('network:dns', $host),
            'ping' => $this->helper->run('network:ping', $host),
            'trace' => $this->helper->run('network:trace', $host),
            default => throw new RuntimeException('Pick a network tool.'),
        };
    }
}
