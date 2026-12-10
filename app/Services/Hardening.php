<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\SecurityScan;
use App\Models\User;
use App\Models\Website;
use Illuminate\Support\Facades\File;

/**
 * WAF flag, hotlink rule, directory password and a malware scan. The scan
 * reads the site files; the host changes become one task.
 */
class Hardening
{
    public function __construct(
        private readonly HostTaskService $tasks,
        private readonly WebsiteFileService $files,
    ) {}

    /**
     * @param  array{waf?: bool, hotlink?: bool, auth_user?: string|null, auth_password?: string|null}  $data
     */
    public function apply(Website $website, User $actor, array $data): HostTask
    {
        $website->update([
            'waf_enabled' => (bool) ($data['waf'] ?? false),
            'hotlink_protection' => (bool) ($data['hotlink'] ?? false),
        ]);

        $rules = $this->rules($website);
        $directory = storage_path('app/private/hardening/'.$website->domain);
        File::ensureDirectoryExists($directory, 0750, true);
        $path = $directory.'/site.conf';

        if (filled($data['auth_user'] ?? null) && filled($data['auth_password'] ?? null)) {
            $user = preg_replace('/[^A-Za-z0-9._-]/', '', (string) $data['auth_user']) ?: 'client';
            $hash = password_hash((string) $data['auth_password'], PASSWORD_BCRYPT);
            file_put_contents($directory.'/htpasswd', $user.':'.$hash."\n");
            $website->update(['dir_auth' => ['user' => $user, 'set_at' => now()->toIso8601String()]]);
            $rules .= $this->authRule($directory.'/htpasswd');
        } else {
            $website->update(['dir_auth' => null]);
        }

        file_put_contents($path, $rules);

        $commands = [
            'install -d -m 755 '.escapeshellarg('/etc/apache2/freenetly/'.$website->domain),
            'install -m 644 '.escapeshellarg($path).' '.escapeshellarg('/etc/apache2/freenetly/'.$website->domain.'/10-hardening.conf'),
        ];

        if ($website->waf_enabled) {
            $modsec = $directory.'/modsec.conf';
            file_put_contents($modsec, $this->modsecurityRules($website));
            $commands[] = 'a2enmod security2';
            $commands[] = 'install -m 644 '.escapeshellarg($modsec).' '.escapeshellarg('/etc/apache2/freenetly/'.$website->domain.'/05-modsec.conf');
        }

        $commands[] = 'apache2ctl configtest';
        $commands[] = 'systemctl reload apache2';

        return $this->tasks->queue($actor, 'hardening', 'Security rules for '.$website->domain, $commands, $website);
    }

    public function scan(Website $website): SecurityScan
    {
        $root = rtrim($this->files->root($website), '/');
        $findings = [];
        $suspicious = 0;

        foreach (File::allFiles($root) as $file) {
            $path = $file->getRelativePathname();

            if (str_starts_with($path, '.trash/')) {
                continue;
            }

            if ($file->getExtension() === 'php') {
                $contents = (string) @file_get_contents($file->getPathname());

                if (preg_match('/eval\s*\(\s*(base64_decode|gzinflate|str_rot13)/i', $contents) === 1) {
                    $suspicious++;
                    $findings[] = ['level' => 'high', 'message' => 'Obfuscated code in '.$path, 'path' => $path];
                }

                if (preg_match('/\$_(POST|GET|REQUEST)\s*\[[^\]]+\]\s*\(/', $contents) === 1) {
                    $findings[] = ['level' => 'high', 'message' => 'A request value is called as code in '.$path, 'path' => $path];
                }
            }

            $perms = fileperms($file->getPathname());

            if ($perms !== false && ($perms & 0002) !== 0) {
                $findings[] = ['level' => 'medium', 'message' => 'World-writable file: '.$path, 'path' => $path];
            }
        }

        $versionFile = $root.'/wp-includes/version.php';

        if (is_file($versionFile) && preg_match('/\$wp_version\s*=\s*[\'"]([^\'"]+)/', (string) file_get_contents($versionFile), $match) === 1) {
            if (version_compare($match[1], '6.4', '<')) {
                $findings[] = ['level' => 'high', 'message' => 'WordPress '.$match[1].' is old. Update to 6.4 or newer.', 'path' => 'wp-includes/version.php'];
            }
        }

        $config = $root.'/wp-config.php';

        if (is_file($config)) {
            if (preg_match("/define\s*\(\s*'WP_DEBUG'\s*,\s*true\s*\)/i", (string) file_get_contents($config)) === 1) {
                $findings[] = ['level' => 'medium', 'message' => 'WP_DEBUG is on in wp-config.php.', 'path' => 'wp-config.php'];
            }

            if (preg_match("/define\s*\(\s*'DISALLOW_FILE_EDIT'\s*,\s*true\s*\)/i", (string) file_get_contents($config)) !== 1) {
                $findings[] = ['level' => 'low', 'message' => 'The WordPress file editor is enabled.', 'path' => 'wp-config.php'];
            }
        }

        if ($suspicious === 0) {
            $findings[] = ['level' => 'ok', 'message' => 'No obfuscated PHP was found.', 'path' => null];
        }

        $scan = SecurityScan::query()->create([
            'website_id' => $website->id,
            'kind' => 'malware',
            'status' => 'done',
            'findings' => $findings,
            'created_at' => now(),
        ]);

        return $scan;
    }

    public function rules(Website $website): string
    {
        $lines = [];

        if ($website->hotlink_protection) {
            $lines[] = '# Hotlink protection for '.$website->domain;
            $lines[] = 'RewriteEngine On';
            $lines[] = 'RewriteCond %{HTTP_REFERER} !^$';
            $lines[] = 'RewriteCond %{HTTP_REFERER} !^https?://(www\\.)?'.$website->domain.' [NC]';
            $lines[] = 'RewriteRule \\.(jpg|jpeg|png|gif|webp|svg|mp4|pdf)$ - [F,NC]';
        }

        return implode("\n", $lines)."\n";
    }

    public function modsecurityRules(Website $website): string
    {
        return implode("\n", [
            'SecRuleEngine On',
            'SecRule REQUEST_URI "@rx (?i)(union\\s+select|information_schema|sleep\\(\\d+\\))" "id:1001,phase:2,deny,status:403,msg:\'SQL injection\'"',
            'SecRule ARGS "@rx <script" "id:1002,phase:2,deny,status:403,msg:\'Cross-site script\'"',
            'SecRule REQUEST_HEADERS:User-Agent "@rx (?i)(sqlmap|nikto|masscan)" "id:1003,phase:1,deny,status:403,msg:\'Scanner\'"',
            '',
        ]);
    }

    private function authRule(string $path): string
    {
        return implode("\n", [
            'AuthType Basic',
            'AuthName "Restricted"',
            'AuthUserFile '.$path,
            'Require valid-user',
        ]);
    }
}
