<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;

/**
 * Rules an account sets for itself: who may reach wp-admin, whether the
 * ModSecurity engine is on for one site, and the fail2ban jail of an account.
 */
class SecurityRules
{
    public function __construct(private readonly HostTaskService $tasks) {}

    /**
     * @param  array<int, string>  $ips
     */
    public function setAdminAllowList(Website $website, User $actor, array $ips): HostTask
    {
        $list = [];

        foreach ($ips as $ip) {
            $ip = trim((string) $ip);

            if ($ip === '') {
                continue;
            }

            if (filter_var($ip, FILTER_VALIDATE_IP) === false && preg_match('#^(\d{1,3}\.){3}\d{1,3}/\d{1,2}$#', $ip) !== 1) {
                throw ValidationException::withMessages(['ips' => 'The address '.$ip.' is not valid.']);
            }

            $list[] = $ip;
        }

        $website->forceFill(['admin_allow_ips' => $list === [] ? null : $list])->save();

        $path = $this->allowListPath($website);
        File::ensureDirectoryExists(dirname($path), 0750, true);
        file_put_contents($path, $this->allowListSnippet($website, $list));

        $task = $this->tasks->queue($actor, 'security', 'Limit wp-admin of '.$website->domain, [
            'install -d -m 755 '.escapeshellarg('/etc/apache2/freenetly/'.$website->domain),
            'install -m 644 '.escapeshellarg($path).' '.escapeshellarg('/etc/apache2/freenetly/'.$website->domain.'/30-admin.conf'),
            'apache2ctl configtest && systemctl reload apache2',
        ], $website);

        app(Auditor::class)->record($actor, 'site.admin_allow_ips', $website, ['ips' => $list]);

        return $task;
    }

    public function setModSecurity(Website $website, User $actor, bool $enabled): HostTask
    {
        $website->forceFill(['modsecurity' => $enabled])->save();

        $task = $this->tasks->queue(
            $actor,
            'security',
            ($enabled ? 'Turn on' : 'Turn off').' ModSecurity for '.$website->domain,
            [
                ($enabled ? 'a2enmod' : 'a2dismod').' security2',
                'apache2ctl configtest',
                'systemctl reload apache2',
            ],
            $website,
        );

        app(Auditor::class)->record($actor, 'site.modsecurity', $website, ['enabled' => $enabled]);

        return $task;
    }

    /**
     * @param  array{maxretry?: int|string|null, bantime?: int|string|null, findtime?: int|string|null}  $settings
     */
    public function fail2ban(User $actor, User $account, array $settings): HostTask
    {
        if (! $actor->isAdmin() && ! $actor->is($account)) {
            throw ValidationException::withMessages(['account' => 'This account is not yours.']);
        }

        $jail = [
            'maxretry' => max(1, min(50, (int) ($settings['maxretry'] ?? 5))),
            'bantime' => max(60, min(604800, (int) ($settings['bantime'] ?? 3600))),
            'findtime' => max(60, min(86400, (int) ($settings['findtime'] ?? 600))),
        ];

        $name = 'freenetly-'.($account->username ?: $account->id);
        $path = storage_path('app/private/security/'.$name.'.local');
        File::ensureDirectoryExists(dirname($path), 0750, true);

        $lines = [
            '['.$name.']',
            'enabled = true',
            'filter = sshd',
            'port = ssh',
            'logpath = /var/log/auth.log',
        ];

        foreach ($jail as $key => $value) {
            $lines[] = $key.' = '.$value;
        }

        file_put_contents($path, implode(PHP_EOL, $lines).PHP_EOL);

        $task = $this->tasks->queue($actor, 'security', 'Set the fail2ban jail of '.$account->email, [
            'install -m 644 '.escapeshellarg($path).' '.escapeshellarg('/etc/fail2ban/jail.d/'.$name.'.local'),
            'fail2ban-client reload',
        ]);

        app(Auditor::class)->record($actor, 'account.fail2ban', $account, $jail);

        return $task;
    }

    /**
     * @return array<int, string>
     */
    public function allowListSnippet(Website $website, ?array $ips = null): string
    {
        $ips ??= (array) ($website->admin_allow_ips ?? []);

        if ($ips === []) {
            return '# No wp-admin allow list for '.$website->domain.PHP_EOL;
        }

        $lines = [
            '# Written by FreeNetly: wp-admin allow list for '.$website->domain,
            '<LocationMatch "^/wp-admin/">',
            '    Require ip '.implode(' ', $ips),
            '</LocationMatch>',
        ];

        return implode(PHP_EOL, $lines).PHP_EOL;
    }

    public function allowListPath(Website $website): string
    {
        return storage_path('app/private/security/'.$website->domain.'-admin.conf');
    }
}
