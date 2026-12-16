<?php

namespace App\Services;

use App\Models\Mailbox;
use App\Models\PanelSetting;
use RuntimeException;

/**
 * Makes the webmail link that signs one mailbox in. Roundcube checks the
 * signed token with its freenetly_autologin plugin.
 */
class WebmailLogin
{
    public const KEY_SETTING = 'webmail_sso_key';

    /**
     * The link works for two minutes. A copied link is useless after that.
     */
    private const LIFETIME = 120;

    public function __construct(
        private readonly PanelHelper $helper,
        private readonly WebmailInstaller $installer,
    ) {}

    /**
     * Null when webmail is not installed, the mailbox is off, or the panel
     * does not know the password of the mailbox.
     *
     * @throws RuntimeException when the shared key cannot be saved
     */
    public function link(Mailbox $mailbox): ?string
    {
        $base = rtrim($this->installer->url(), '/');
        $password = (string) $mailbox->webmail_password;

        if ($base === '' || $password === '' || ! $mailbox->active || $mailbox->suspended) {
            return null;
        }

        $payload = self::encode([
            'u' => $mailbox->email,
            'p' => $password,
            'e' => time() + self::LIFETIME,
        ]);

        $token = $payload.'.'.hash_hmac('sha256', $payload, $this->key());

        return $base.'/?_task=login&_freenetly='.rawurlencode($token);
    }

    /**
     * The key is shared with Roundcube through the helper. It is made once.
     *
     * @throws RuntimeException
     */
    public function key(): string
    {
        $key = trim((string) PanelSetting::get(self::KEY_SETTING, ''));

        if ($key !== '') {
            return $key;
        }

        $key = bin2hex(random_bytes(32));

        $this->helper->run('webmail:sso-key', $key);
        PanelSetting::put(self::KEY_SETTING, $key);

        return $key;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function encode(array $data): string
    {
        return rtrim(strtr(base64_encode(json_encode($data, JSON_THROW_ON_ERROR)), '+/', '-_'), '=');
    }
}
