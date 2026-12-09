<?php

namespace App\Services;

use Illuminate\Http\Request;

final class InstallerAccess
{
    public function token(): string
    {
        $path = $this->tokenPath();

        if (is_file($path)) {
            $token = trim((string) file_get_contents($path));

            if ($token !== '') {
                return $token;
            }
        }

        $token = bin2hex(random_bytes(16));
        $directory = dirname($path);

        if (! is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        file_put_contents($path, $token);

        return $token;
    }

    public function allows(Request $request): bool
    {
        if (in_array($request->ip(), ['127.0.0.1', '::1'], true)) {
            return true;
        }

        $provided = (string) ($request->query('token') ?? $request->header('X-Panel-Token', ''));

        return $provided !== '' && hash_equals($this->token(), $provided);
    }

    private function tokenPath(): string
    {
        return storage_path('app/'.config('panel.installer.token_file', 'panel-install.token'));
    }
}
