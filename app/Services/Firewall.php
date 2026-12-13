<?php

namespace App\Services;

/**
 * Reads and changes the firewall (ufw) and the login bans (fail2ban) through
 * the privileged helper.
 */
class Firewall
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array{ufw: bool, active: bool, rules: list<array{port: string, action: string, from: string}>}
     */
    public function status(): array
    {
        return $this->decode($this->helper->run('firewall:status'), [
            'ufw' => false,
            'active' => false,
            'rules' => [],
        ]);
    }

    /**
     * @return array{installed: bool, jails: list<array{name: string, banned: list<string>}>}
     */
    public function fail2ban(): array
    {
        return $this->decode($this->helper->run('fail2ban:status'), [
            'installed' => false,
            'jails' => [],
        ]);
    }

    public function allow(string $port): void
    {
        $this->helper->run('firewall:allow', $port);
    }

    public function remove(string $port): void
    {
        $this->helper->run('firewall:delete', $port);
    }

    public function enable(): void
    {
        $this->helper->run('firewall:enable');
    }

    public function disable(): void
    {
        $this->helper->run('firewall:disable');
    }

    public function ban(string $jail, string $ip): void
    {
        $this->helper->run('fail2ban:ban', $jail, $ip);
    }

    public function unban(string $jail, string $ip): void
    {
        $this->helper->run('fail2ban:unban', $jail, $ip);
    }

    /**
     * @template T of array<string, mixed>
     *
     * @param  T  $fallback
     * @return T
     */
    private function decode(string $json, array $fallback): array
    {
        $data = json_decode($json, true);

        return is_array($data) ? array_merge($fallback, $data) : $fallback;
    }
}
