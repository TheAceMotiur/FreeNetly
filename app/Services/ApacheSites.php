<?php

namespace App\Services;

/**
 * Reads Apache site state and asks the privileged helper to change it.
 */
class ApacheSites
{
    public function __construct(private readonly PanelHelper $helper) {}

    public function exists(string $domain): bool
    {
        return is_file($this->configPath($domain));
    }

    public function isEnabled(string $domain): bool
    {
        return is_link($this->enabledPath($domain)) || is_file($this->enabledPath($domain));
    }

    /**
     * Ask Apache to read every vhost file. A syntax error means the next
     * reload or restart fails, so the alert check calls this every hour.
     */
    public function checkConfig(): void
    {
        $this->helper->run('apache:check');
    }

    public function create(string $domain, string $phpVersion): void
    {
        $this->helper->run('site:create', $domain, $phpVersion);
    }

    public function secure(string $domain, string $email): void
    {
        $this->helper->run('site:secure', $domain, $email);
    }

    /**
     * Send every HTTP visitor to HTTPS and add HSTS to the HTTPS site.
     */
    public function forceHttps(string $domain, bool $on): void
    {
        $this->helper->run('site:force-https', $domain, $on ? 'on' : 'off');
    }

    public function changePhp(string $domain, string $phpVersion): void
    {
        $this->helper->run('site:php', $domain, $phpVersion);
    }

    public function changePhpSettings(string $domain, int $memoryMb, int $maxExecution, int $uploadMb, int $maxChildren): void
    {
        $this->helper->run(
            'site:php-settings',
            $domain,
            (string) $memoryMb,
            (string) $maxExecution,
            (string) $uploadMb,
            (string) $maxChildren,
        );
    }

    /**
     * Save the PHP version, limits, and the extension set of one site.
     *
     * @param  list<string>|null  $extensions  null uses the server default extensions
     */
    public function configurePhp(
        string $domain,
        string $version,
        int $memoryMb,
        int $maxExecution,
        int $uploadMb,
        int $maxChildren,
        ?array $extensions,
    ): void {
        $this->helper->run(
            'site:php-config',
            $domain,
            $version,
            (string) $memoryMb,
            (string) $maxExecution,
            (string) $uploadMb,
            (string) $maxChildren,
            $extensions === null ? 'default' : 'custom',
            implode(',', $extensions ?? []),
        );
    }

    /**
     * Show the bandwidth page instead of the site, or open the site again.
     */
    public function limitBandwidth(string $domain, bool $blocked): void
    {
        $this->helper->run('site:limit', $domain, $blocked ? 'on' : 'off');
    }

    public function logs(string $domain, string $type, int $lines = 200): string
    {
        return $this->helper->run('site:logs', $domain, $type, (string) $lines);
    }

    public function diskUsage(string $domain): string
    {
        return $this->helper->run('site:disk', $domain);
    }

    public function delete(string $domain, bool $deleteFiles = false): void
    {
        $this->helper->run('site:delete', $domain, $deleteFiles ? 'delete' : 'archive');
    }

    public function enable(string $domain): void
    {
        $this->helper->run('site:enable', $domain);
    }

    public function disable(string $domain): void
    {
        $this->helper->run('site:disable', $domain);
    }

    public function documentRoot(string $domain): string
    {
        return rtrim((string) config('panel.web_root'), '/')
            .'/'.$domain
            .'/'.config('panel.document_root');
    }

    public function configPath(string $domain): string
    {
        return rtrim((string) config('panel.sites_available'), '/').'/'.$domain.'.conf';
    }

    public function enabledPath(string $domain): string
    {
        return rtrim((string) config('panel.sites_enabled'), '/').'/'.$domain.'.conf';
    }
}
