<?php

namespace App\Services;

use App\Models\PanelSetting;
use RuntimeException;

/**
 * Installs Roundcube through the helper and keeps the webmail address.
 */
class WebmailInstaller
{
    public const SETTING = 'webmail_url';

    public function __construct(private readonly PanelHelper $helper) {}

    public function url(): string
    {
        $saved = trim((string) PanelSetting::get(self::SETTING, ''));

        return $saved !== '' ? $saved : trim((string) config('panel.webmail_url'));
    }

    /**
     * @return array{url: string, output: string}
     */
    public function install(string $host): array
    {
        $output = $this->helper->runLong('webmail:install', $host);
        $url = trim((string) strtok($output, "\n"));

        if (preg_match('#^https?://#', $url) !== 1) {
            $urlHost = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false
                ? '['.$host.']'
                : $host;
            $url = 'http://'.$urlHost.'/webmail';
        }

        PanelSetting::put(self::SETTING, $url);

        return ['url' => $url, 'output' => trim($output)];
    }

    /**
     * Rewrite the Roundcube settings, the sign-on plugin and the Apache
     * handler without a package install.
     */
    public function refresh(): string
    {
        return trim($this->helper->runLong('webmail:refresh'));
    }

    public function saveUrl(?string $url): void
    {
        $url = trim((string) $url);

        if ($url !== '' && preg_match('#^https?://[A-Za-z0-9._~:/?#@!$&()*+,;=%+-]+$#', $url) !== 1) {
            throw new RuntimeException('Use a web address that starts with http:// or https://.');
        }

        PanelSetting::put(self::SETTING, $url !== '' ? $url : null);
    }
}
