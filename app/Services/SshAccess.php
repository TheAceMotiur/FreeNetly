<?php

namespace App\Services;

use App\Models\HostTask;
use App\Models\SshKey;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * SSH keys and shell access for one account. The key is stored in the panel
 * and added to the account home by a host task.
 */
class SshAccess
{
    public function __construct(private readonly HostTaskService $tasks) {}

    public function add(User $user, string $name, string $publicKey): SshKey
    {
        $key = trim($publicKey);
        $parts = preg_split('/\s+/', $key) ?: [];

        if (count($parts) < 2 || preg_match('/^(ssh-rsa|ssh-ed25519|ecdsa-sha2-nistp(256|384|521)|sk-ssh-ed25519@openssh.com)$/', $parts[0]) !== 1) {
            throw ValidationException::withMessages(['public_key' => 'Paste an OpenSSH public key that starts with ssh-rsa or ssh-ed25519.']);
        }

        if (base64_decode($parts[1], true) === false) {
            throw ValidationException::withMessages(['public_key' => 'The key body is not valid base64.']);
        }

        $fingerprint = 'SHA256:'.substr(rtrim(base64_encode(hash('sha256', $parts[1], true)), '='), 0, 43);

        $record = SshKey::query()->create([
            'user_id' => $user->id,
            'name' => $name !== '' ? $name : 'Key '.now()->format('Y-m-d'),
            'public_key' => $key,
            'fingerprint' => $fingerprint,
        ]);

        if (filled($user->username)) {
            $path = '/home/'.$user->username.'/.ssh/authorized_keys';

            $this->tasks->queue($user, 'ssh', 'Add SSH key for '.$user->username, [
                'mkdir -p '.escapeshellarg(dirname($path)),
                'chmod 700 '.escapeshellarg(dirname($path)),
                'grep -qF '.escapeshellarg($key).' '.escapeshellarg($path).' || echo '.escapeshellarg($key).' >> '.escapeshellarg($path),
                'chmod 600 '.escapeshellarg($path),
                'chown -R '.escapeshellarg($user->username.':'.$user->username).' '.escapeshellarg(dirname($path)),
            ]);
        }

        return $record;
    }

    public function remove(SshKey $key, User $actor): HostTask
    {
        $owner = $key->user;
        $public = $key->public_key;
        $key->delete();

        $path = '/home/'.($owner->username ?? '').'/.ssh/authorized_keys';

        return $this->tasks->queue($actor, 'ssh', 'Remove SSH key for '.$owner->username, [
            'test -f '.escapeshellarg($path).' && grep -vF '.escapeshellarg($public).' '.escapeshellarg($path).' > '.escapeshellarg($path.'.tmp').' || true',
            'test -f '.escapeshellarg($path.'.tmp').' && mv '.escapeshellarg($path.'.tmp').' '.escapeshellarg($path).' || true',
        ]);
    }

    public function toggleShell(User $user, bool $enabled): HostTask
    {
        $user->forceFill(['shell_enabled' => $enabled])->save();
        $shell = $enabled ? '/bin/bash' : '/usr/sbin/nologin';

        return $this->tasks->queue($user, 'ssh', ($enabled ? 'Enable' : 'Disable').' shell for '.$user->username, [
            'usermod -s '.$shell.' '.escapeshellarg((string) $user->username),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function payload(User $user): array
    {
        return [
            'shellEnabled' => $user->shell_enabled,
            'username' => $user->username,
            'keys' => $user->sshKeys()->latest('id')->get()->map(fn (SshKey $key): array => [
                'id' => $key->id,
                'name' => $key->name,
                'fingerprint' => $key->fingerprint,
                'createdAt' => $key->created_at?->format('M j, Y'),
            ])->values(),
        ];
    }
}
