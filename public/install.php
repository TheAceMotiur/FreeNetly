<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| OneNetly installer and updater
|--------------------------------------------------------------------------
|
| First run (no storage/app/installed.lock):
|   Fill the site details, admin account, database and integrations.
|   The script writes .env, runs the migrations, seeds the plans, creates
|   the admin account and writes the lock file.
|
| After install (lock file exists):
|   The script is an updater. You must log in with an admin account from
|   this site first. Then you can edit the details or run the update
|   (migrations and cache clear).
|
*/

error_reporting(E_ALL);
ini_set('display_errors', '0');

session_name('onenetly_install');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

const INSTALLER_VERSION = '1.0.0';

$basePath = dirname(__DIR__);
$envPath = $basePath.'/.env';
$envExamplePath = $basePath.'/.env.example';
$lockPath = $basePath.'/storage/app/installed.lock';
$sqlitePath = $basePath.'/database/database.sqlite';
$self = $_SERVER['SCRIPT_NAME'] ?? '/install.php';
$baseUrl = rtrim(str_replace('\\', '/', dirname($self)), '/');
$isInstalled = is_file($lockPath);

/* ---------- Small helpers ---------- */

function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function postValue(string $key): string
{
    return trim((string) ($_POST[$key] ?? ''));
}

function isHttpUrl(string $url): bool
{
    if (! filter_var($url, FILTER_VALIDATE_URL)) {
        return false;
    }

    return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true);
}

function isHostname(string $host): bool
{
    return strlen($host) <= 253 && (bool) preg_match('/^[a-z0-9]([a-z0-9.-]*[a-z0-9])?$/i', $host);
}

function redirectSelf(string $self): never
{
    header('Location: '.$self, true, 303);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['install_flash'][] = ['type' => $type, 'message' => $message];
}

function pullFlashes(): array
{
    $flashes = $_SESSION['install_flash'] ?? [];
    unset($_SESSION['install_flash']);

    return $flashes;
}

function csrfToken(): string
{
    if (empty($_SESSION['install_csrf'])) {
        $_SESSION['install_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['install_csrf'];
}

function verifyCsrf(): bool
{
    return isset($_POST['_token'], $_SESSION['install_csrf'])
        && is_string($_POST['_token'])
        && hash_equals($_SESSION['install_csrf'], $_POST['_token']);
}

/* ---------- .env helpers ---------- */

function envLoad(string $path): array
{
    if (! is_file($path)) {
        return [];
    }

    $values = [];

    foreach (preg_split("/\r\n|\n|\r/", (string) file_get_contents($path)) as $line) {
        if (! preg_match('/^\s*([A-Z][A-Z0-9_]*)\s*=\s*(.*)\s*$/', $line, $matches)) {
            continue;
        }

        $value = $matches[2];

        if (strlen($value) >= 2 && $value[0] === "'" && $value[-1] === "'") {
            $value = str_replace(["\\'", '\\\\'], ["'", '\\'], substr($value, 1, -1));
        } elseif (strlen($value) >= 2 && $value[0] === '"' && $value[-1] === '"') {
            $value = str_replace(['\\"', '\\\\'], ['"', '\\'], substr($value, 1, -1));
        }

        $values[$matches[1]] = $value;
    }

    return $values;
}

function envFormat(string $value): string
{
    $value = str_replace(["\r", "\n"], ' ', $value);

    if ($value === '') {
        return '';
    }

    if (preg_match('/^[A-Za-z0-9_\.\,\:\/@+\-=]+$/', $value)) {
        return $value;
    }

    return "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $value)."'";
}

/**
 * Set keys in the .env file and keep all other lines. A null value removes
 * the key (the line is commented out). When the .env file does not exist,
 * it starts from $baseContent.
 */
function envSet(string $path, string $baseContent, array $values): void
{
    if (! is_file($path)) {
        if (@file_put_contents($path, $baseContent) === false) {
            throw new RuntimeException('Cannot write the .env file.');
        }
    }

    $lines = preg_split("/\r\n|\n|\r/", rtrim((string) file_get_contents($path), "\n"));
    $remaining = $values;

    foreach ($lines as $index => $line) {
        if (preg_match('/^\s*#?\s*([A-Z][A-Z0-9_]*)\s*=/', $line, $matches) && array_key_exists($matches[1], $remaining)) {
            $key = $matches[1];
            $value = $remaining[$key];

            if ($value === null) {
                $lines[$index] = '# '.ltrim($line, "# \t");
            } else {
                $lines[$index] = $key.'='.envFormat((string) $value);
            }

            unset($remaining[$key]);
        }
    }

    foreach ($remaining as $key => $value) {
        if ($value !== null) {
            $lines[] = $key.'='.envFormat((string) $value);
        }
    }

    if (@file_put_contents($path, implode("\n", $lines)."\n", LOCK_EX) === false) {
        throw new RuntimeException('Cannot write the .env file. Check the file permissions.');
    }
}

function clearConfigCache(string $basePath): void
{
    $cached = $basePath.'/bootstrap/cache/config.php';

    if (is_file($cached)) {
        @unlink($cached);
    }
}

/* ---------- Composer helpers ---------- */

function canRunCommands(): bool
{
    return function_exists('proc_open')
        || function_exists('shell_exec')
        || function_exists('exec')
        || function_exists('system')
        || function_exists('passthru');
}

/**
 * Run a command. Returns [exit code, combined output].
 *
 * @param  list<string>  $command
 * @return array{0: int, 1: string}
 */
function runProcess(array $command, string $cwd, int $timeout = 300): array
{
    if (function_exists('proc_open')) {
        return runProcessWithProcOpen($command, $cwd, $timeout);
    }

    if (! function_exists('shell_exec') && ! function_exists('exec')) {
        throw new RuntimeException('PHP cannot run commands on this server (proc_open, shell_exec and exec are disabled). Ask your host to enable PHP command functions.');
    }

    $line = implode(' ', array_map('escapeshellarg', $command));
    $line = 'cd '.escapeshellarg($cwd)
        .' && HOME='.escapeshellarg($cwd.'/storage/app')
        .' COMPOSER_HOME='.escapeshellarg($cwd.'/storage/app/composer')
        .' COMPOSER_NO_INTERACTION=1 COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_MEMORY_LIMIT=-1 '
        .$line.' 2>&1; echo "__ONENETLY_EXIT:$?"';

    if (function_exists('shell_exec')) {
        $raw = @shell_exec($line);
    } else {
        $lines = [];
        @exec($line, $lines);
        $raw = implode("\n", $lines);
    }

    if (! is_string($raw)) {
        throw new RuntimeException('The command did not run. Ask your host to enable PHP command functions (proc_open, shell_exec or exec).');
    }

    $code = 1;

    if (preg_match('/__ONENETLY_EXIT:(\d+)\s*$/', $raw, $matches)) {
        $code = (int) $matches[1];
        $raw = (string) preg_replace('/__ONENETLY_EXIT:\d+\s*$/', '', $raw);
    }

    return [$code, $raw];
}

/**
 * Run a command without a shell. Returns [exit code, combined output].
 *
 * @param  list<string>  $command
 * @return array{0: int, 1: string}
 */
function runProcessWithProcOpen(array $command, string $cwd, int $timeout = 300): array
{
    $descriptors = [
        0 => ['pipe', 'r'],
        1 => ['pipe', 'w'],
        2 => ['pipe', 'w'],
    ];

    $env = [
        'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
        'HOME' => $cwd.'/storage/app',
        'COMPOSER_HOME' => $cwd.'/storage/app/composer',
        'COMPOSER_NO_INTERACTION' => '1',
        'COMPOSER_ALLOW_SUPERUSER' => '1',
        'COMPOSER_MEMORY_LIMIT' => '-1',
    ];

    $process = @proc_open($command, $descriptors, $pipes, $cwd, $env);

    if (! is_resource($process)) {
        throw new RuntimeException('Cannot start a command on this server. Check that proc_open is allowed.');
    }

    fclose($pipes[0]);
    stream_set_blocking($pipes[1], false);
    stream_set_blocking($pipes[2], false);

    $output = '';
    $started = microtime(true);
    $exitCode = null;

    while (true) {
        $read = [$pipes[1], $pipes[2]];
        $write = null;
        $except = null;
        @stream_select($read, $write, $except, 0, 200000);

        foreach ($read as $pipe) {
            $chunk = stream_get_contents($pipe);

            if (is_string($chunk) && $chunk !== '') {
                $output .= $chunk;
            }
        }

        $status = proc_get_status($process);

        if (! $status['running']) {
            $exitCode = $status['exitcode'];
            break;
        }

        if (microtime(true) - $started > $timeout) {
            @proc_terminate($process);
            @proc_close($process);

            throw new RuntimeException('The command took too long and was stopped.');
        }
    }

    $output .= (string) stream_get_contents($pipes[1]);
    $output .= (string) stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    proc_close($process);

    return [(int) $exitCode, $output];
}

/**
 * Find a PHP command line program (version 8.3 or newer).
 */
function phpCli(string $basePath): string
{
    static $cli = null;

    if ($cli !== null) {
        return $cli;
    }

    $candidates = [];

    if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
        $candidates[] = rtrim(PHP_BINDIR, '/\\').'/php';
    }

    if (defined('PHP_BINARY') && PHP_BINARY !== '' && ! preg_match('/fpm|cgi/i', basename(PHP_BINARY))) {
        $candidates[] = PHP_BINARY;
    }

    $candidates[] = 'php';

    foreach (array_values(array_unique($candidates)) as $candidate) {
        try {
            [$code, $output] = runProcess([$candidate, '-r', 'echo PHP_VERSION;'], $basePath, 15);
        } catch (Throwable) {
            continue;
        }

        if ($code === 0 && version_compare(trim($output), '8.3.0', '>=')) {
            return $cli = $candidate;
        }
    }

    throw new RuntimeException('No PHP 8.3 command line program was found on this server. Ask your host to enable the PHP command line (CLI).');
}

function hasUnzipCommand(string $basePath): bool
{
    static $has = null;

    if ($has !== null) {
        return $has;
    }

    try {
        [$code] = runProcess(['unzip', '-v'], $basePath, 10);

        return $has = ($code === 0);
    } catch (Throwable) {
        return $has = false;
    }
}

/**
 * Download composer.phar to the site root when it is not there yet.
 */
function ensureComposer(string $basePath): string
{
    $composer = $basePath.'/composer.phar';

    if (is_file($composer) && filesize($composer) > 100000) {
        return $composer;
    }

    $url = 'https://getcomposer.org/download/latest-stable/composer.phar';
    $data = false;

    if (function_exists('curl_init')) {
        $curl = curl_init($url);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT => 90,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_USERAGENT => 'OneNetly-Installer/'.INSTALLER_VERSION,
        ]);
        $response = curl_exec($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        curl_close($curl);

        if ($status === 200 && is_string($response)) {
            $data = $response;
        }
    }

    if ($data === false && ini_get('allow_url_fopen')) {
        $context = stream_context_create([
            'http' => ['timeout' => 90, 'user_agent' => 'OneNetly-Installer/'.INSTALLER_VERSION],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $response = @file_get_contents($url, false, $context);

        if (is_string($response)) {
            $data = $response;
        }
    }

    if (! is_string($data) || strlen($data) < 100000) {
        throw new RuntimeException('Cannot download Composer. Upload composer.phar to the site root (next to artisan) and try again.');
    }

    if (@file_put_contents($composer, $data, LOCK_EX) === false) {
        throw new RuntimeException('Cannot write composer.phar in the site root. Check the folder permissions.');
    }

    return $composer;
}

/**
 * Install the PHP packages (vendor/) with Composer, using composer.lock.
 */
function installComposer(string $basePath): string
{
    @set_time_limit(600);
    @ignore_user_abort(true);

    $php = phpCli($basePath);
    $composer = ensureComposer($basePath);

    [$check, $checkOutput] = runProcess([$php, $composer, '--version', '--no-ansi'], $basePath, 60);

    if ($check !== 0) {
        throw new RuntimeException("Composer cannot run on this server.\n".trim($checkOutput));
    }

    [$code, $output] = runProcess([
        $php,
        $composer,
        'install',
        '--no-dev',
        '--prefer-dist',
        '--no-interaction',
        '--optimize-autoloader',
        '--no-progress',
    ], $basePath, 600);

    if ($code !== 0) {
        $tail = trim($output);

        if (mb_strlen($tail) > 3000) {
            $tail = mb_substr($tail, -3000);
        }

        throw new RuntimeException('Composer failed (exit code '.$code.').'."\n".$tail);
    }

    clearConfigCache($basePath);

    if (! is_file($basePath.'/vendor/autoload.php')) {
        throw new RuntimeException('Composer finished, but vendor/autoload.php is still missing.');
    }

    return trim($output);
}

/* ---------- Laravel helpers ---------- */

function bootLaravel(string $basePath): \Illuminate\Foundation\Application
{
    if (! is_file($basePath.'/vendor/autoload.php')) {
        throw new RuntimeException('Composer packages are missing. Run "composer install" first.');
    }

    require_once $basePath.'/vendor/autoload.php';

    $app = require $basePath.'/bootstrap/app.php';
    $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    return $app;
}

function bootedApp(string $basePath): ?\Illuminate\Foundation\Application
{
    static $app = false;

    if ($app === false) {
        try {
            $app = bootLaravel($basePath);
        } catch (Throwable) {
            $app = null;
        }
    }

    return $app ?: null;
}

function currentInstallAdmin(string $basePath): ?array
{
    $id = $_SESSION['install_admin_id'] ?? null;

    if (! $id || ! bootedApp($basePath)) {
        return null;
    }

    try {
        $user = \App\Models\User::find($id);

        if ($user && $user->is_admin) {
            return ['id' => $user->id, 'name' => $user->name, 'email' => $user->email];
        }
    } catch (Throwable) {
        return null;
    }

    return null;
}

function writeLock(string $lockPath): void
{
    $previous = [];

    if (is_file($lockPath)) {
        $decoded = json_decode((string) file_get_contents($lockPath), true);
        $previous = is_array($decoded) ? $decoded : [];
    }

    $now = gmdate('c');
    $data = [
        'installed_at' => $previous['installed_at'] ?? $now,
        'updated_at' => $now,
        'installer_version' => INSTALLER_VERSION,
    ];

    @mkdir(dirname($lockPath), 0775, true);

    if (@file_put_contents($lockPath, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n", LOCK_EX) === false) {
        throw new RuntimeException('Cannot write storage/app/installed.lock.');
    }
}

/* ---------- Requirement checks ---------- */

function requirementChecks(string $basePath, string $envPath): array
{
    $checks = [
        'PHP 8.3 or newer' => version_compare(PHP_VERSION, '8.3.0', '>='),
    ];

    if (is_file($basePath.'/vendor/autoload.php')) {
        $checks['PHP packages (vendor/) installed'] = true;
    } else {
        $checks['PHP can run commands (for Composer)'] = canRunCommands();
        $checks['Zip support for Composer (PHP zip or unzip)'] = extension_loaded('zip') || hasUnzipCommand($basePath);
    }

    return $checks + [
        '.env file is writable' => is_file($envPath) ? is_writable($envPath) : is_writable($basePath),
        'storage/ and storage/app/ are writable' => is_writable($basePath.'/storage') && is_writable($basePath.'/storage/app'),
        'bootstrap/cache/ is writable' => is_writable($basePath.'/bootstrap/cache'),
        'PDO driver for SQLite or MySQL' => extension_loaded('pdo_sqlite') || extension_loaded('pdo_mysql'),
    ];
}

/* ---------- Install / update actions ---------- */

/**
 * Validate the site details and integrations. Returns [env values, errors].
 */
function validateDetails(array $input, bool $updating): array
{
    $errors = [];

    $siteName = trim((string) ($input['site_name'] ?? ''));
    $appUrl = rtrim(trim((string) ($input['app_url'] ?? '')), '/');
    $freenetlyUrl = rtrim(trim((string) ($input['freenetly_url'] ?? '')), '/');
    $freenetlyToken = trim((string) ($input['freenetly_token'] ?? ''));
    $rcId = trim((string) ($input['resellerclub_reseller_id'] ?? ''));
    $rcKey = trim((string) ($input['resellerclub_api_key'] ?? ''));
    $rcEnv = trim((string) ($input['resellerclub_env'] ?? 'sandbox'));
    $ns1 = trim((string) ($input['resellerclub_ns1'] ?? ''));
    $ns2 = trim((string) ($input['resellerclub_ns2'] ?? ''));

    if ($siteName === '' || mb_strlen($siteName) > 80) {
        $errors[] = 'Site name is required and must be 80 characters or fewer.';
    }

    if (! isHttpUrl($appUrl)) {
        $errors[] = 'Site URL must be a valid address that starts with http:// or https://.';
    }

    if ($freenetlyUrl !== '' && ! isHttpUrl($freenetlyUrl)) {
        $errors[] = 'FreeNetly URL must be a valid http(s) address, or empty.';
    }

    if (! in_array($rcEnv, ['sandbox', 'test', 'live'], true)) {
        $errors[] = 'ResellerClub environment must be sandbox, test or live.';
    }

    if ($ns1 !== '' && ! isHostname($ns1)) {
        $errors[] = 'Nameserver 1 must be a hostname such as ns1.onenetly.com.';
    }

    if ($ns2 !== '' && ! isHostname($ns2)) {
        $errors[] = 'Nameserver 2 must be a hostname such as ns2.onenetly.com.';
    }

    $values = [
        'APP_NAME' => $siteName,
        'APP_URL' => $appUrl,
        'FREENETLY_URL' => $freenetlyUrl,
        'RESELLERCLUB_RESELLER_ID' => $rcId,
        'RESELLERCLUB_ENV' => $rcEnv,
    ];

    if ($freenetlyToken !== '') {
        $values['FREENETLY_TOKEN'] = $freenetlyToken;
    }

    if ($rcKey !== '') {
        $values['RESELLERCLUB_API_KEY'] = $rcKey;
    }

    if ($ns1 !== '') {
        $values['RESELLERCLUB_NS1'] = $ns1;
    } elseif (! $updating) {
        $values['RESELLERCLUB_NS1'] = 'ns1.onenetly.com';
    }

    if ($ns2 !== '') {
        $values['RESELLERCLUB_NS2'] = $ns2;
    } elseif (! $updating) {
        $values['RESELLERCLUB_NS2'] = 'ns2.onenetly.com';
    }

    return [$values, $errors];
}

function testDatabase(string $driver, array $db, string $sqlitePath): void
{
    if ($driver === 'sqlite') {
        if (! extension_loaded('pdo_sqlite')) {
            throw new RuntimeException('The PHP SQLite driver (pdo_sqlite) is not enabled.');
        }

        $folder = dirname($sqlitePath);

        if (! is_dir($folder) || ! is_writable($folder)) {
            throw new RuntimeException('The database/ folder is not writable.');
        }

        if (! is_file($sqlitePath) && ! @touch($sqlitePath)) {
            throw new RuntimeException('Cannot create database/database.sqlite.');
        }

        if (! is_writable($sqlitePath)) {
            throw new RuntimeException('database/database.sqlite is not writable.');
        }

        new PDO('sqlite:'.$sqlitePath);

        return;
    }

    if (! extension_loaded('pdo_mysql')) {
        throw new RuntimeException('The PHP MySQL driver (pdo_mysql) is not enabled.');
    }

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $db['host'], $db['port'], $db['database']);

    try {
        new PDO($dsn, $db['username'], $db['password'], [
            PDO::ATTR_TIMEOUT => 5,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);
    } catch (PDOException $exception) {
        throw new RuntimeException('MySQL connection failed: '.$exception->getMessage());
    }
}

/* ---------- First run: install ---------- */

$installErrors = [];
$installedNow = false;
$adminUrl = $baseUrl.'/admin';
$homeUrl = $baseUrl === '' ? '/' : $baseUrl.'/';

if (! $isInstalled) {
    $checks = requirementChecks($basePath, $envPath);
    $checksOk = ! in_array(false, $checks, true);

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install_composer') {
        if (! verifyCsrf()) {
            flash('error', 'Your session expired. Reload the page and try again.');
            redirectSelf($self);
        }

        if ($checksOk) {
            try {
                installComposer($basePath);
                flash('success', 'PHP packages (vendor/) are installed. You can install the site now.');
            } catch (Throwable $exception) {
                flash('error', 'PHP packages failed: '.$exception->getMessage());
            }
        } else {
            flash('error', 'Fix the failed requirements first, then install the PHP packages.');
        }

        redirectSelf($self);
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'install') {
        if (! verifyCsrf()) {
            $installErrors[] = 'Your session expired. Reload the page and try again.';
        }

        if ($checksOk) {
            $siteName = postValue('site_name');
            $appUrl = rtrim(postValue('app_url'), '/');
            $adminName = postValue('admin_name');
            $adminEmail = strtolower(postValue('admin_email'));
            $adminPassword = (string) ($_POST['admin_password'] ?? '');
            $adminPasswordConfirm = (string) ($_POST['admin_password_confirmation'] ?? '');

            $driver = postValue('db_driver');
            $db = [
                'host' => postValue('db_host') ?: '127.0.0.1',
                'port' => (int) (postValue('db_port') ?: 3306),
                'database' => postValue('db_database'),
                'username' => postValue('db_username'),
                'password' => (string) ($_POST['db_password'] ?? ''),
            ];

            [$details, $detailErrors] = validateDetails($_POST, false);
            $installErrors = array_merge($installErrors, $detailErrors);

            if ($adminName === '' || mb_strlen($adminName) > 80) {
                $installErrors[] = 'Admin name is required.';
            }

            if (! filter_var($adminEmail, FILTER_VALIDATE_EMAIL)) {
                $installErrors[] = 'Admin email must be a valid email address.';
            }

            if (strlen($adminPassword) < 8) {
                $installErrors[] = 'Admin password must have at least 8 characters.';
            }

            if ($adminPassword !== $adminPasswordConfirm) {
                $installErrors[] = 'The admin passwords do not match.';
            }

            if (! in_array($driver, ['sqlite', 'mysql'], true)) {
                $installErrors[] = 'Database type must be SQLite or MySQL.';
            }

            if ($driver === 'mysql') {
                if ($db['database'] === '' || $db['username'] === '') {
                    $installErrors[] = 'MySQL needs a database name and a username.';
                }

                if ($db['port'] < 1 || $db['port'] > 65535) {
                    $installErrors[] = 'MySQL port must be between 1 and 65535.';
                }
            }

            if (! $installErrors) {
                try {
                    testDatabase($driver, $db, $sqlitePath);

                    $baseContent = is_file($envExamplePath) ? (string) file_get_contents($envExamplePath) : '';
                    $existing = envLoad($envPath);
                    $appKey = $existing['APP_KEY'] ?? '';

                    if ($appKey === '') {
                        $appKey = 'base64:'.base64_encode(random_bytes(32));
                    }

                    $envValues = array_merge($details, [
                        'APP_ENV' => 'production',
                        'APP_DEBUG' => 'false',
                        'APP_KEY' => $appKey,
                        'DB_CONNECTION' => $driver,
                    ]);

                    if ($driver === 'mysql') {
                        $envValues['DB_HOST'] = $db['host'];
                        $envValues['DB_PORT'] = (string) $db['port'];
                        $envValues['DB_DATABASE'] = $db['database'];
                        $envValues['DB_USERNAME'] = $db['username'];
                        $envValues['DB_PASSWORD'] = $db['password'];
                    } else {
                        $envValues['DB_HOST'] = null;
                        $envValues['DB_PORT'] = null;
                        $envValues['DB_DATABASE'] = null;
                        $envValues['DB_USERNAME'] = null;
                        $envValues['DB_PASSWORD'] = null;
                    }

                    envSet($envPath, $baseContent, $envValues);
                    clearConfigCache($basePath);

                    if (! is_file($basePath.'/vendor/autoload.php')) {
                        installComposer($basePath);
                    }

                    bootLaravel($basePath);

                    \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);

                    if (\App\Models\HostingPlan::count() === 0) {
                        \Illuminate\Support\Facades\Artisan::call('db:seed', [
                            '--class' => \Database\Seeders\PlansSeeder::class,
                            '--force' => true,
                        ]);
                    }

                    \Illuminate\Support\Facades\Artisan::call('optimize:clear');

                    $admin = \App\Models\User::where('email', $adminEmail)->first() ?? new \App\Models\User;
                    $admin->name = $adminName;
                    $admin->email = $adminEmail;
                    $admin->password = \Illuminate\Support\Facades\Hash::make($adminPassword);
                    $admin->is_admin = true;
                    $admin->email_verified_at = now();
                    $admin->save();

                    writeLock($lockPath);

                    $installedNow = true;
                } catch (Throwable $exception) {
                    $installErrors[] = 'Install failed: '.$exception->getMessage();
                }
            }
        } else {
            $installErrors[] = 'Fix the failed requirements first, then install.';
        }
    }

    $flashes = pullFlashes();
    $oldValue = static fn (string $key, string $default = ''): string => e($_POST[$key] ?? $default);

    $defaultUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https' : 'http')
        .'://'.($_SERVER['HTTP_HOST'] ?? 'localhost');

    pageStart('Install', $baseUrl);

    if ($installedNow): ?>
        <div class="install-head">
            <span class="eyebrow">OneNetly installer</span>
            <h1>Installation complete.</h1>
            <p>The site is ready. The installer is now locked. To use it again for updates, log in with an admin account.</p>
        </div>

        <div class="install-card">
            <h2>Next steps</h2>
            <dl class="kv">
                <dt>Admin panel</dt>
                <dd><a href="<?= e($adminUrl) ?>" style="text-decoration: underline; text-underline-offset: 3px;"><?= e($adminUrl) ?></a></dd>
                <dt>Admin email</dt>
                <dd class="mono"><?= $oldValue('admin_email') ?></dd>
                <dt>Updater</dt>
                <dd>Open <span class="mono"><?= e($self) ?></span> and log in with the admin email and password.</dd>
                <dt>Lock file</dt>
                <dd class="mono muted">storage/app/installed.lock</dd>
            </dl>
            <div class="install-actions">
                <a href="<?= e($adminUrl) ?>" class="btn btn-light">Open admin panel</a>
                <a href="<?= e($homeUrl) ?>" class="btn btn-outline">Open site</a>
            </div>
        </div>
    <?php else: ?>
        <div class="install-head">
            <span class="eyebrow">OneNetly installer · First run</span>
            <h1>Set up your site.</h1>
            <p>Fill the details below. The installer runs Composer for the PHP packages, writes <span class="mono">.env</span>, runs the database migrations, adds the default hosting plans and creates your admin account.</p>
        </div>

        <?php if ($flashes): ?>
            <?php foreach ($flashes as $item): ?>
                <div class="alert <?= $item['type'] === 'error' ? 'alert-error' : 'alert-success' ?>" role="<?= $item['type'] === 'error' ? 'alert' : 'status' ?>" style="white-space: pre-line;"><?= e($item['message']) ?></div>
            <?php endforeach; ?>
        <?php endif; ?>

        <?php if ($installErrors): ?>
            <div class="alert alert-error" role="alert">
                <div>
                    <?php foreach ($installErrors as $error): ?>
                        <div><?= e($error) ?></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="install-card">
            <h2>Requirements</h2>
            <div class="checks">
                <?php foreach ($checks as $label => $ok): ?>
                    <div class="check-row">
                        <span><?= e($label) ?></span>
                        <span class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? 'OK' : 'Missing' ?></span>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($checksOk && ! is_file($basePath.'/vendor/autoload.php')): ?>
                <p class="hint" style="margin: 14px 0 0;">The PHP packages (<span class="mono">vendor/</span>) are not installed yet. Click <span class="mono">Install OneNetly</span> and the installer runs Composer first. You can also run Composer now.</p>
                <form method="POST" action="<?= e($self) ?>" style="margin-top: 10px;">
                    <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
                    <input type="hidden" name="action" value="install_composer">
                    <button type="submit" class="btn btn-outline btn-sm">Install PHP packages (Composer)</button>
                </form>
            <?php elseif ($checksOk): ?>
                <p class="hint" style="margin: 14px 0 0;">The PHP packages (<span class="mono">vendor/</span>) are installed.</p>
            <?php endif; ?>
        </div>

        <?php if ($checksOk): ?>
        <form method="POST" action="<?= e($self) ?>" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="install">

            <div class="install-card">
                <h2>Site</h2>
                <div class="install-grid">
                    <div class="field">
                        <label for="site_name">Site name</label>
                        <input class="input" id="site_name" name="site_name" type="text" maxlength="80" required value="<?= $oldValue('site_name', 'OneNetly') ?>">
                    </div>
                    <div class="field">
                        <label for="app_url">Site URL</label>
                        <input class="input" id="app_url" name="app_url" type="url" required placeholder="https://example.com" value="<?= $oldValue('app_url', $defaultUrl) ?>">
                        <p class="hint">Public address of the site, with http:// or https://.</p>
                    </div>
                </div>
            </div>

            <div class="install-card">
                <h2>Admin account</h2>
                <div class="install-grid">
                    <div class="field">
                        <label for="admin_name">Admin name</label>
                        <input class="input" id="admin_name" name="admin_name" type="text" maxlength="80" required value="<?= $oldValue('admin_name') ?>">
                    </div>
                    <div class="field">
                        <label for="admin_email">Admin email</label>
                        <input class="input" id="admin_email" name="admin_email" type="email" required value="<?= $oldValue('admin_email') ?>">
                    </div>
                    <div class="field">
                        <label for="admin_password">Password</label>
                        <input class="input" id="admin_password" name="admin_password" type="password" minlength="8" required>
                        <p class="hint">At least 8 characters.</p>
                    </div>
                    <div class="field">
                        <label for="admin_password_confirmation">Repeat password</label>
                        <input class="input" id="admin_password_confirmation" name="admin_password_confirmation" type="password" minlength="8" required>
                    </div>
                </div>
            </div>

            <div class="install-card">
                <h2>Database</h2>
                <div class="install-grid">
                    <div class="field full">
                        <label for="db_driver">Database type</label>
                        <select class="select" id="db_driver" name="db_driver">
                            <option value="sqlite" <?= ($_POST['db_driver'] ?? 'sqlite') === 'sqlite' ? 'selected' : '' ?>>SQLite (file, no setup needed)</option>
                            <option value="mysql" <?= ($_POST['db_driver'] ?? '') === 'mysql' ? 'selected' : '' ?>>MySQL / MariaDB</option>
                        </select>
                        <p class="hint">SQLite uses <span class="mono">database/database.sqlite</span>. For MySQL, create an empty database first.</p>
                    </div>
                </div>

                <div id="mysql-fields" class="install-grid" style="margin-top: 16px;">
                    <div class="field">
                        <label for="db_host">MySQL host</label>
                        <input class="input" id="db_host" name="db_host" type="text" value="<?= $oldValue('db_host', '127.0.0.1') ?>">
                    </div>
                    <div class="field">
                        <label for="db_port">MySQL port</label>
                        <input class="input" id="db_port" name="db_port" type="number" min="1" max="65535" value="<?= $oldValue('db_port', '3306') ?>">
                    </div>
                    <div class="field">
                        <label for="db_database">Database name</label>
                        <input class="input" id="db_database" name="db_database" type="text" value="<?= $oldValue('db_database') ?>">
                    </div>
                    <div class="field">
                        <label for="db_username">Username</label>
                        <input class="input" id="db_username" name="db_username" type="text" value="<?= $oldValue('db_username') ?>">
                    </div>
                    <div class="field full">
                        <label for="db_password">Password</label>
                        <input class="input" id="db_password" name="db_password" type="password">
                    </div>
                </div>
            </div>

            <div class="install-card">
                <h2>Integrations (optional)</h2>
                <p class="hint" style="margin-bottom: 16px;">You can add these now or later in the updater or in <span class="mono">.env</span>.</p>
                <div class="install-grid">
                    <div class="field">
                        <label for="freenetly_url">FreeNetly panel URL</label>
                        <input class="input" id="freenetly_url" name="freenetly_url" type="url" placeholder="https://panel.example.com:2087" value="<?= $oldValue('freenetly_url') ?>">
                    </div>
                    <div class="field">
                        <label for="freenetly_token">FreeNetly API token</label>
                        <input class="input" id="freenetly_token" name="freenetly_token" type="password" placeholder="fn_...">
                    </div>
                    <div class="field">
                        <label for="resellerclub_reseller_id">ResellerClub reseller ID</label>
                        <input class="input" id="resellerclub_reseller_id" name="resellerclub_reseller_id" type="text" value="<?= $oldValue('resellerclub_reseller_id') ?>">
                    </div>
                    <div class="field">
                        <label for="resellerclub_api_key">ResellerClub API key</label>
                        <input class="input" id="resellerclub_api_key" name="resellerclub_api_key" type="password">
                    </div>
                    <div class="field">
                        <label for="resellerclub_env">ResellerClub environment</label>
                        <select class="select" id="resellerclub_env" name="resellerclub_env">
                            <?php foreach (['sandbox', 'test', 'live'] as $env): ?>
                                <option value="<?= e($env) ?>" <?= ($_POST['resellerclub_env'] ?? 'sandbox') === $env ? 'selected' : '' ?>><?= e(ucfirst($env)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field"></div>
                    <div class="field">
                        <label for="resellerclub_ns1">Nameserver 1</label>
                        <input class="input" id="resellerclub_ns1" name="resellerclub_ns1" type="text" value="<?= $oldValue('resellerclub_ns1', 'ns1.onenetly.com') ?>">
                    </div>
                    <div class="field">
                        <label for="resellerclub_ns2">Nameserver 2</label>
                        <input class="input" id="resellerclub_ns2" name="resellerclub_ns2" type="text" value="<?= $oldValue('resellerclub_ns2', 'ns2.onenetly.com') ?>">
                    </div>
                </div>
            </div>

            <div class="install-actions">
                <button type="submit" class="btn btn-light">Install OneNetly</button>
                <span class="hint" style="margin: 0;">The site is locked to the installer after this step.</span>
            </div>
        </form>

        <script>
        (function () {
            var select = document.getElementById('db_driver');
            var box = document.getElementById('mysql-fields');
            function toggle() {
                box.style.display = select.value === 'mysql' ? '' : 'none';
            }
            select.addEventListener('change', toggle);
            toggle();
        })();
        </script>
        <?php endif; ?>
    <?php endif;

    pageEnd();
    exit;
}

/* ---------- After install: updater (admin login required) ---------- */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = (string) ($_POST['action'] ?? '');

    if (! verifyCsrf()) {
        flash('error', 'Your session expired. Reload the page and try again.');
        redirectSelf($self);
    }

    if ($action === 'login') {
        $email = strtolower(postValue('email'));
        $password = (string) ($_POST['password'] ?? '');

        try {
            bootLaravel($basePath);

            $user = \App\Models\User::where('email', $email)->where('is_admin', true)->first();

            if ($user && \Illuminate\Support\Facades\Hash::check($password, $user->password)) {
                session_regenerate_id(true);
                $_SESSION['install_admin_id'] = $user->id;
                flash('success', 'Logged in as '.$user->email.'. You can update now.');
                redirectSelf($self);
            }

            usleep(400000);
            flash('error', 'Admin login failed. Use an admin email and password from this site.');
        } catch (Throwable $exception) {
            flash('error', 'Cannot check the admin login: '.$exception->getMessage());
        }

        redirectSelf($self);
    }

    if ($action === 'logout') {
        unset($_SESSION['install_admin_id']);
        session_regenerate_id(true);
        redirectSelf($self);
    }

    $admin = currentInstallAdmin($basePath);

    if ($admin === null) {
        flash('error', 'Log in with an admin account first.');
        redirectSelf($self);
    }

    if ($action === 'save_details') {
        [$values, $errors] = validateDetails($_POST, true);

        if ($errors) {
            foreach ($errors as $error) {
                flash('error', $error);
            }
            redirectSelf($self);
        }

        try {
            envSet($envPath, '', $values);
            clearConfigCache($basePath);
            flash('success', 'Details saved to .env.');
        } catch (Throwable $exception) {
            flash('error', 'Cannot save .env: '.$exception->getMessage());
        }

        redirectSelf($self);
    }

    if ($action === 'run_update') {
        try {
            @set_time_limit(900);
            installComposer($basePath);
            bootLaravel($basePath);
            \Illuminate\Support\Facades\Artisan::call('optimize:clear');
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
            $output = trim(\Illuminate\Support\Facades\Artisan::output());
            writeLock($lockPath);
            flash('success', 'Update finished. PHP packages are up to date. '.($output !== '' ? $output : 'Nothing to migrate.'));
        } catch (Throwable $exception) {
            flash('error', 'Update failed: '.$exception->getMessage());
        }

        redirectSelf($self);
    }

    redirectSelf($self);
}

$flashes = pullFlashes();
$admin = currentInstallAdmin($basePath);
$env = envLoad($envPath);
$lock = json_decode((string) @file_get_contents($lockPath), true);
$lock = is_array($lock) ? $lock : [];

pageStart($admin ? 'Update' : 'Admin login', $baseUrl);
?>

<div class="install-head">
    <span class="eyebrow">OneNetly installer · Installed</span>
    <h1><?= $admin ? 'Update your site.' : 'Admin login.' ?></h1>
    <p>
        <?php if ($admin): ?>
            Signed in as <span class="mono"><?= e($admin['email']) ?></span>. Edit the site details or run the update after you upload new files.
        <?php else: ?>
            This site is already installed. The installer is locked. Log in with an admin account to update.
        <?php endif; ?>
    </p>
</div>

<?php foreach ($flashes as $item): ?>
    <div class="alert <?= $item['type'] === 'error' ? 'alert-error' : 'alert-success' ?>" role="<?= $item['type'] === 'error' ? 'alert' : 'status' ?>" style="white-space: pre-line;"><?= e($item['message']) ?></div>
<?php endforeach; ?>

<?php if (! $admin): ?>
    <div class="install-card">
        <h2>Admin login</h2>
        <form method="POST" action="<?= e($self) ?>" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="login">
            <div class="install-grid">
                <div class="field full">
                    <label for="email">Admin email</label>
                    <input class="input" id="email" name="email" type="email" required autofocus>
                </div>
                <div class="field full">
                    <label for="password">Password</label>
                    <input class="input" id="password" name="password" type="password" required>
                </div>
            </div>
            <div class="install-actions">
                <button type="submit" class="btn btn-light">Log in</button>
                <a href="<?= e($homeUrl) ?>" class="btn btn-outline">Back to site</a>
            </div>
        </form>
    </div>
<?php else: ?>
    <div class="install-card">
        <div style="display: flex; flex-wrap: wrap; gap: 12px; align-items: center; justify-content: space-between;">
            <h2 style="margin: 0;">Site details</h2>
            <form method="POST" action="<?= e($self) ?>">
                <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
                <input type="hidden" name="action" value="logout">
                <button type="submit" class="btn btn-outline btn-sm">Log out</button>
            </form>
        </div>

        <form method="POST" action="<?= e($self) ?>" style="margin-top: 18px;" autocomplete="off">
            <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="save_details">
            <div class="install-grid">
                <div class="field">
                    <label for="site_name">Site name</label>
                    <input class="input" id="site_name" name="site_name" type="text" maxlength="80" required value="<?= e($_POST['site_name'] ?? ($env['APP_NAME'] ?? 'OneNetly')) ?>">
                </div>
                <div class="field">
                    <label for="app_url">Site URL</label>
                    <input class="input" id="app_url" name="app_url" type="url" required value="<?= e($_POST['app_url'] ?? ($env['APP_URL'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="freenetly_url">FreeNetly panel URL</label>
                    <input class="input" id="freenetly_url" name="freenetly_url" type="url" placeholder="https://panel.example.com:2087" value="<?= e($_POST['freenetly_url'] ?? ($env['FREENETLY_URL'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="freenetly_token">FreeNetly API token</label>
                    <input class="input" id="freenetly_token" name="freenetly_token" type="password" placeholder="Leave blank to keep current value">
                </div>
                <div class="field">
                    <label for="resellerclub_reseller_id">ResellerClub reseller ID</label>
                    <input class="input" id="resellerclub_reseller_id" name="resellerclub_reseller_id" type="text" value="<?= e($_POST['resellerclub_reseller_id'] ?? ($env['RESELLERCLUB_RESELLER_ID'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="resellerclub_api_key">ResellerClub API key</label>
                    <input class="input" id="resellerclub_api_key" name="resellerclub_api_key" type="password" placeholder="Leave blank to keep current value">
                </div>
                <div class="field">
                    <label for="resellerclub_env">ResellerClub environment</label>
                    <select class="select" id="resellerclub_env" name="resellerclub_env">
                        <?php $currentEnv = $_POST['resellerclub_env'] ?? ($env['RESELLERCLUB_ENV'] ?? 'sandbox'); ?>
                        <?php foreach (['sandbox', 'test', 'live'] as $option): ?>
                            <option value="<?= e($option) ?>" <?= $currentEnv === $option ? 'selected' : '' ?>><?= e(ucfirst($option)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field"></div>
                <div class="field">
                    <label for="resellerclub_ns1">Nameserver 1</label>
                    <input class="input" id="resellerclub_ns1" name="resellerclub_ns1" type="text" placeholder="Leave blank to keep current value" value="<?= e($_POST['resellerclub_ns1'] ?? ($env['RESELLERCLUB_NS1'] ?? '')) ?>">
                </div>
                <div class="field">
                    <label for="resellerclub_ns2">Nameserver 2</label>
                    <input class="input" id="resellerclub_ns2" name="resellerclub_ns2" type="text" placeholder="Leave blank to keep current value" value="<?= e($_POST['resellerclub_ns2'] ?? ($env['RESELLERCLUB_NS2'] ?? '')) ?>">
                </div>
            </div>
            <p class="hint" style="margin-top: 14px;">Secrets and empty nameservers are left as they are. Clear the FreeNetly URL field to turn the integration off.</p>
            <div class="install-actions">
                <button type="submit" class="btn btn-light">Save details</button>
            </div>
        </form>
    </div>

    <div class="install-card">
        <h2>Run update</h2>
        <p class="muted" style="font-size: 14px;">Use this after you upload new files. It runs Composer to update the PHP packages, applies new database migrations and clears the cached config, routes and views. Your data is not removed.</p>
        <dl class="kv">
            <dt>Installed</dt>
            <dd class="mono muted"><?= e($lock['installed_at'] ?? '—') ?></dd>
            <dt>Last update</dt>
            <dd class="mono muted"><?= e($lock['updated_at'] ?? '—') ?></dd>
            <dt>Installer</dt>
            <dd class="mono muted"><?= e(INSTALLER_VERSION) ?></dd>
            <dt>Lock file</dt>
            <dd class="mono muted">storage/app/installed.lock</dd>
        </dl>
        <form method="POST" action="<?= e($self) ?>" style="margin-top: 18px;">
            <input type="hidden" name="_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="run_update">
            <button type="submit" class="btn btn-light">Run update</button>
        </form>
    </div>

    <div class="install-links">
        <a href="<?= e($adminUrl) ?>">Open admin panel</a>
        <a href="<?= e($homeUrl) ?>">Open site</a>
    </div>
<?php endif; ?>

<?php
pageEnd();
exit;

/* ---------- Page frame ---------- */

function pageStart(string $title, string $baseUrl): void
{
    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($title) ?> — OneNetly</title>
    <meta name="robots" content="noindex">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=inter:400,500,600,700,800|jetbrains-mono:400,500" rel="stylesheet">
    <link rel="stylesheet" href="<?= e($baseUrl) ?>/css/app.css?v=3">
    <style>
        .install-shell { max-width: 820px; margin: 0 auto; padding: 38px 22px 80px; }
        .install-brand { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 34px; }
        .install-head h1 { margin-top: 14px; font-size: clamp(1.9rem, 4.4vw, 2.7rem); letter-spacing: -0.04em; }
        .install-head p { margin-top: 10px; max-width: 620px; color: var(--muted); font-size: 15px; }
        .install-card { padding: 26px; margin-top: 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); }
        .install-card h2 { margin-bottom: 16px; font-size: 18px; letter-spacing: -0.025em; }
        .install-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; }
        .install-grid .full { grid-column: 1 / -1; }
        .install-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; margin-top: 22px; }
        .install-links { display: flex; flex-wrap: wrap; gap: 16px; margin-top: 22px; font-size: 14px; color: var(--muted); }
        .install-links a { color: var(--text); text-decoration: underline; text-underline-offset: 3px; }
        .checks { display: grid; gap: 8px; font-size: 14px; }
        .check-row { display: flex; justify-content: space-between; gap: 12px; padding: 9px 12px; border: 1px solid var(--border-soft); border-radius: 10px; background: var(--bg); }
        .check-row .ok { color: var(--green); }
        .check-row .bad { color: var(--red); }
        .install-card .alert { margin-top: 0; }
        @media (max-width: 640px) { .install-grid { grid-template-columns: 1fr; } .install-card { padding: 20px; } }
    </style>
</head>
<body>
    <main class="install-shell">
        <div class="install-brand">
            <a href="<?= e($baseUrl === '' ? '/' : $baseUrl.'/') ?>" class="brand">
                <span class="brand-mark">/</span> OneNetly
            </a>
            <span class="badge badge-white">Installer</span>
        </div>
<?php
}

function pageEnd(): void
{
    ?>
    </main>
</body>
</html><?php
}
