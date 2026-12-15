<?php

namespace App\Services;

use RuntimeException;

/**
 * Checks a server user and password through the root helper. The password is
 * sent on stdin, so it never appears in a command line.
 */
class SystemAuth
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array{username: string, name: string, admin: bool}|null
     */
    public function verify(string $username, string $password): ?array
    {
        $username = trim($username);

        if ($password === '' || ! preg_match('/^[A-Za-z_][A-Za-z0-9_-]{0,31}$/', $username)) {
            return null;
        }

        try {
            $output = $this->helper->runInput($password, 'auth:verify', $username);
        } catch (RuntimeException) {
            return null;
        }

        $fields = [];

        foreach (preg_split('/\R/', $output) ?: [] as $line) {
            $parts = explode('=', $line, 2);

            if (count($parts) === 2) {
                $fields[trim($parts[0])] = trim($parts[1]);
            }
        }

        if (! isset($fields['uid'], $fields['name'])) {
            return null;
        }

        $uid = (int) $fields['uid'];
        $groups = array_values(array_filter(
            array_map('strtolower', preg_split('/[\s,]+/', $fields['groups'] ?? '') ?: []),
        ));

        $admin = $uid === 0
            || strtolower($username) === strtolower((string) config('panel.admin_user'))
            || array_intersect($groups, ['sudo', 'admin', 'wheel']) !== [];

        return [
            'username' => $username,
            'name' => $fields['name'] !== '' ? $fields['name'] : $username,
            'admin' => $admin,
        ];
    }
}
