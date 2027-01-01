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

$candidates = [];
if (defined('PHP_BINDIR') && PHP_BINDIR !== '') {
    $candidates[] = rtrim(PHP_BINDIR, '/\\').'/php';
}
if (defined('PHP_BINARY') && PHP_BINARY !== '' && ! preg_match('/fpm|cgi/i', basename(PHP_BINARY))) {
    $candidates[] = PHP_BINARY;
}
$candidates[] = '/usr/local/bin/php';
$candidates[] = '/usr/bin/php';
$candidates[] = '/usr/bin/php8.3';
$php = '';
foreach ($candidates as $candidate) {
    if (is_executable($candidate)) {
        $php = $candidate;
        break;
    }
}
if ($php === '') {
    echo "No PHP CLI found.\n";
    exit(1);
}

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

$command = [$php, $composer, 'install', '--no-dev', '--prefer-dist', '--no-interaction', '--optimize-autoloader', '--no-progress'];
$descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['redirect', 1]];
$env = [
    'PATH' => getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin',
    'HOME' => $base.'/storage/app',
    'COMPOSER_HOME' => $base.'/storage/app/composer',
    'COMPOSER_NO_INTERACTION' => '1',
    'COMPOSER_ALLOW_SUPERUSER' => '1',
    'COMPOSER_MEMORY_LIMIT' => '-1',
];
$process = @proc_open($command, $descriptors, $pipes, $base, $env);
if (! is_resource($process)) {
    echo "proc_open failed.\n";
    exit(1);
}
fclose($pipes[0]);
$output = (string) stream_get_contents($pipes[1]);
fclose($pipes[1]);
$code = proc_close($process);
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
