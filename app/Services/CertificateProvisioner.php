<?php

namespace App\Services;

use App\Models\Website;

/**
 * A generated SSL virtual host reads /etc/letsencrypt/live/<domain>/, so that
 * directory must hold a key and a certificate before the config test runs.
 *
 * This creates a self-signed certificate. A signed certificate can replace the
 * same two files later without touching the virtual host.
 */
final class CertificateProvisioner
{
    public function __construct(
        private readonly CommandRunner $runner,
        private readonly ServiceProbe $probe,
    ) {}

    public function directory(Website $website): string
    {
        return '/etc/letsencrypt/live/'.$website->domain;
    }

    public function exists(Website $website): bool
    {
        return is_file($this->directory($website).'/fullchain.pem')
            && is_file($this->directory($website).'/privkey.pem');
    }

    /**
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    public function ensure(Website $website): array
    {
        if ($this->exists($website)) {
            return $this->result('kept', 'The certificate for '.$website->domain.' is already in place.');
        }

        if ($this->probe->path(['openssl']) === null) {
            return $this->result('failed', 'openssl is not on PATH, so no certificate was created for '.$website->domain.'.');
        }

        $directory = $this->directory($website);

        if (! is_dir($directory) && ! @mkdir($directory, 0750, true) && ! is_dir($directory)) {
            return $this->result('failed', 'The directory '.$directory.' could not be created.');
        }

        $run = $this->runner->run([
            'openssl', 'req', '-x509', '-nodes', '-newkey', 'rsa:2048', '-days', '825',
            '-keyout', $directory.'/privkey.pem',
            '-out', $directory.'/fullchain.pem',
            '-subj', '/CN='.$website->domain,
            '-addext', 'subjectAltName=DNS:'.$website->domain.',DNS:www.'.$website->domain,
        ], 60.0);

        return $run['exit'] === 0
            ? $this->result('created', 'A self-signed certificate was created for '.$website->domain.'.', $run)
            : $this->result('failed', 'The certificate for '.$website->domain.' could not be created.', $run);
    }

    /**
     * @param  array{command: string, exit: int|null, output: string}  $run
     * @return array{status: string, detail: string, command: string|null, output: string|null, exit: int|null}
     */
    private function result(string $status, string $detail, array $run = []): array
    {
        return [
            'status' => $status,
            'detail' => $detail,
            'command' => $run['command'] ?? null,
            'output' => $run['output'] ?? null,
            'exit' => $run['exit'] ?? null,
        ];
    }
}
