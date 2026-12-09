<?php

namespace App\Services;

use Illuminate\Validation\ValidationException;
use ZipArchive;

/**
 * Writes a real WHMCS server module for this panel: one PHP file plus a readme.
 * The module calls /json-api with the WHM header, exactly like the cPanel
 * server module does with a WHM server.
 */
class WhmcsModule
{
    public function moduleCode(): string
    {
        return <<<'PHP'
<?php

if (! defined('WHMCS')) {
    die('This file cannot be accessed directly');
}

function freenetly_MetaData(): array
{
    return [
        'DisplayName' => 'FreeNetly Hosting',
        'APIVersion' => '1.1',
        'RequiresServer' => true,
        'DefaultNonSSLPort' => '80',
        'DefaultSSLPort' => '443',
    ];
}

function freenetly_api(array $params, string $command, array $arguments = []): array
{
    $host = $params['serverhostname'] ?: $params['serverip'];
    $secure = ! empty($params['serversecure']);
    $port = $params['serverport'] ?: ($secure ? 443 : 80);
    $scheme = $secure ? 'https' : 'http';

    $url = $scheme.'://'.$host.':'.$port.'/json-api/'.$command;

    if ($arguments !== []) {
        $url .= '?'.http_build_query($arguments);
    }

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_HTTPHEADER => [
            'Authorization: WHM '.$params['serverusername'].':'.$params['serverpassword'],
            'Accept: application/json',
        ],
    ]);

    $body = curl_exec($ch);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        return ['result' => 0, 'reason' => $curlError ?: 'No answer from the panel.'];
    }

    $data = json_decode($body, true);

    if (! is_array($data) || ! isset($data['metadata'])) {
        return ['result' => 0, 'reason' => 'The panel did not return a WHM answer.', 'raw' => $body];
    }

    return [
        'result' => (int) $data['metadata']['result'],
        'reason' => (string) $data['metadata']['reason'],
        'data' => $data['data'] ?? [],
        'raw' => $data,
    ];
}

function freenetly_TestConnection(array $params): array
{
    $answer = freenetly_api($params, 'version');

    return [
        'success' => $answer['result'] === 1,
        'error' => $answer['result'] === 1 ? null : $answer['reason'],
    ];
}

function freenetly_CreateAccount(array $params): string
{
    $answer = freenetly_api($params, 'createacct', [
        'username' => $params['username'],
        'domain' => $params['domain'],
        'password' => $params['password'],
        'plan' => $params['configoption1'] ?? '',
        'contactemail' => $params['clientsdetails']['email'] ?? '',
    ]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_SuspendAccount(array $params): string
{
    $answer = freenetly_api($params, 'suspendacct', ['user' => $params['username']]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_UnsuspendAccount(array $params): string
{
    $answer = freenetly_api($params, 'unsuspendacct', ['user' => $params['username']]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_TerminateAccount(array $params): string
{
    $answer = freenetly_api($params, 'removeacct', ['username' => $params['username']]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_ChangePackage(array $params): string
{
    $answer = freenetly_api($params, 'changepackage', [
        'user' => $params['username'],
        'pkg' => $params['configoption1'] ?? '',
    ]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_ChangePassword(array $params): string
{
    $answer = freenetly_api($params, 'passwd', [
        'user' => $params['username'],
        'password' => $params['password'],
    ]);

    return $answer['result'] === 1 ? 'success' : $answer['reason'];
}

function freenetly_UsageUpdate(array $params): string
{
    $answer = freenetly_api($params, 'accountsummary', ['user' => $params['username']]);

    if ($answer['result'] !== 1) {
        return $answer['reason'];
    }

    update_query('tblhosting', [
        'diskusage' => $answer['data']['usage']['disk_mb']['used'] ?? 0,
        'disklimit' => $answer['data']['usage']['disk_mb']['limit'] ?? 0,
        'bwusage' => 0,
        'bwlimit' => 0,
        'lastupdate' => date('Y-m-d H:i:s'),
    ], ['id' => $params['serviceid']]);

    return 'success';
}

function freenetly_ClientArea(array $params): array
{
    return [
        'templatefile' => 'templates/overview',
        'vars' => ['domain' => $params['domain']],
    ];
}
PHP;
    }

    public function readme(): string
    {
        return <<<'TXT'
FreeNetly WHMCS server module
=============================

1. Copy freenetly.php to modules/servers/freenetly/freenetly.php in WHMCS.
2. Create a server in WHMCS: Setup > Products/Services > Servers.
   Hostname: the panel host or IP.
   Use SSL: yes if the panel has a certificate.
   Port: the panel HTTPS port (443, or 8000 in development).
   Username: a panel administrator username, or a reseller username.
   Access Hash: an API token that has the "whm" ability.
3. Add a product and pick "FreeNetly Hosting" as the module.
   Set the plan name in the product's module settings (option 1).
4. The panel records the call in the API log, so a failed call is easy to find.

The panel does not listen on WHM port 2087. Use its normal HTTPS port.
TXT;
    }

    /**
     * @return array<string, string>
     */
    public function files(): array
    {
        return [
            'modules/servers/freenetly/freenetly.php' => $this->moduleCode(),
            'README.txt' => $this->readme(),
        ];
    }

    public function build(): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw ValidationException::withMessages(['module' => 'The zip extension is not enabled on this server.']);
        }

        $directory = storage_path((string) config('panel.whmcs.directory', 'app/private/whmcs'));

        if (! is_dir($directory)) {
            mkdir($directory, 0750, true);
        }

        $path = $directory.'/freenetly-whmcs.zip';
        $zip = new ZipArchive;

        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw ValidationException::withMessages(['module' => 'The module file could not be created.']);
        }

        foreach ($this->files() as $name => $contents) {
            $zip->addFromString($name, $contents);
        }

        $zip->close();

        return $path;
    }
}
