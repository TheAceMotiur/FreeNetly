<?php

declare(strict_types=1);

if (($_GET['k'] ?? '') !== 'fix-16a1c9') {
    http_response_code(404);
    exit;
}

@set_time_limit(600);
@ignore_user_abort(true);
header('Content-Type: text/plain; charset=utf-8');

$base = __DIR__;

/**
 * @param  list<string>  $command
 * @return array{0: int, 1: string}
 */
function run_cmd(array $command, string $cwd): array
{
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]];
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
        return [127, 'proc_open failed'];
    }
    fclose($pipes[0]);
    $output = (string) stream_get_contents($pipes[1]);
    fclose($pipes[1]);

    return [proc_close($process), $output];
}

$candidates = [];
if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
    $candidates[] = rtrim(PHP_BINDIR, '/\\').'/php';
}
if (defined('PHP_BINARY') && PHP_BINARY !== '' && ! preg_match('/fpm|cgi/i', basename(PHP_BINARY))) {
    $candidates[] = PHP_BINARY;
}
$candidates = array_merge($candidates, [
    'php',
    '/usr/local/bin/php',
    '/usr/bin/php',
    '/usr/bin/php8.3',
    '/usr/bin/php8.4',
    '/usr/bin/php8.5',
    '/opt/alt/php83/usr/bin/php',
    '/opt/alt/php84/usr/bin/php',
    '/opt/alt/php85/usr/bin/php',
    '/opt/cpanel/ea-php83/root/usr/bin/php',
    '/opt/cpanel/ea-php84/root/usr/bin/php',
    '/opt/cpanel/ea-php85/root/usr/bin/php',
]);

$probe = 'echo PHP_VERSION."|".(extension_loaded("phar") ? "phar" : "nophar")."|".(extension_loaded("zip") ? "zip" : "nozip");';
$php = '';
$bestVersion = '';
foreach (array_values(array_unique($candidates)) as $candidate) {
    if ($candidate === '') {
        continue;
    }
    if (str_contains($candidate, '/') && ! is_executable($candidate)) {
        continue;
    }
    [$code, $output] = run_cmd([$candidate, '-r', $probe], $base);
    $line = trim($output);
    echo "candidate {$candidate}: code={$code} {$line}\n";
    if ($code !== 0) {
        continue;
    }
    $parts = explode('|', $line);
    if (count($parts) < 3) {
        continue;
    }
    if (version_compare($parts[0], '8.3.0', '>=') && $parts[1] === 'phar' && version_compare($parts[0], $bestVersion, '>')) {
        $php = $candidate;
        $bestVersion = $parts[0];
    }
}
if (isset($_GET['probe'])) {
    exit;
}
if ($php === '') {
    echo "No PHP CLI with phar found.\n";
    exit(1);
}
echo "Using {$php} ({$bestVersion})\n";

$composer = $base.'/composer.phar';
if (! is_file($composer) || filesize($composer) < 100000) {
    $data = @file_get_contents('https://getcomposer.org/download/latest-stable/composer.phar');
    if (! is_string($data) || strlen($data) < 100000) {
        echo "Composer download failed.\n";
        exit(1);
    }
    if (@file_put_contents($composer, $data, LOCK_EX) === false) {
        echo "Cannot write composer.phar.\n";
        exit(1);
    }
}

[$code, $output] = run_cmd([$php, $composer, 'install', '--no-dev', '--prefer-dist', '--no-interaction', '--optimize-autoloader', '--no-progress', '--no-scripts', '--ignore-platform-req=php'], $base);
echo "exit={$code}\n{$output}\n";

if ($code === 0) {
    @mkdir($base.'/storage/app', 0775, true);
    @mkdir($base.'/storage/framework/cache/data', 0775, true);
    @mkdir($base.'/storage/framework/sessions', 0775, true);
    @mkdir($base.'/storage/framework/views', 0775, true);
    @mkdir($base.'/storage/logs', 0775, true);
    $lock = $base.'/storage/app/installed.lock';
    if (! is_file($lock)) {
        @file_put_contents($lock, json_encode([
            'installed_at' => gmdate('c'),
            'updated_at' => gmdate('c'),
            'installer_version' => '1.0.0',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
    }
    @unlink($composer);
    echo "repair complete\n";
}
