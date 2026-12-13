<?php

namespace App\Services;

use RuntimeException;

/**
 * The certificate of the panel ports (2083 and 2087). The helper reads the
 * current file and writes a new one. A Let's Encrypt request uses the ACME
 * folder that install.sh creates.
 */
class PanelCertificate
{
    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * @return array{present: bool, subject: string, issuer: string, until: string, days: int, self_signed: bool, hostname: string}
     */
    public function status(): array
    {
        $default = [
            'present' => false,
            'subject' => '',
            'issuer' => '',
            'until' => '',
            'days' => 0,
            'self_signed' => true,
            'hostname' => '',
        ];

        $data = json_decode($this->helper->run('panel:cert-status'), true);

        return is_array($data) ? array_merge($default, $data) : $default;
    }

    /**
     * Install a certificate and its key. The helper checks that they match.
     */
    public function install(string $certificate, string $key): void
    {
        $dir = storage_path('app/cert');

        if (! is_dir($dir) && ! @mkdir($dir, 0750, true) && ! is_dir($dir)) {
            throw new RuntimeException('The folder for the upload could not be made.');
        }

        $certPath = $dir.'/upload-cert.pem';
        $keyPath = $dir.'/upload-key.pem';

        try {
            if (@file_put_contents($certPath, $certificate) === false || @file_put_contents($keyPath, $key) === false) {
                throw new RuntimeException('The upload could not be saved.');
            }

            $this->helper->run('panel:cert-install', $certPath, $keyPath);
        } finally {
            @unlink($certPath);
            @unlink($keyPath);
        }
    }

    /**
     * Ask Let's Encrypt for a certificate. The domain must point at this
     * server and port 80 must be open.
     */
    public function request(string $hostname, string $email): string
    {
        return $this->helper->runLong('panel:cert-letsencrypt', $hostname, $email);
    }
}
