<?php

namespace App\Services;

/**
 * PHP modules that a site can select in the PHP selector.
 *
 * The list comes from the modules installed for each PHP version on this
 * server. When no module folder is present, for example on a test machine,
 * the panel shows a small list of common modules.
 */
class PhpExtensions
{
    public const NAME_REGEX = '/^[a-z0-9_]{1,40}$/';

    /**
     * PHP versions that ionCube does not make a Loader for.
     *
     * @var list<string>
     */
    public const NO_IONCUBE = ['8.0', '8.6'];

    /**
     * @var array<string, string>
     */
    private const LABELS = [
        'bcmath' => 'BC Math',
        'bz2' => 'Bzip2',
        'calendar' => 'Calendar',
        'curl' => 'cURL',
        'dba' => 'DBA',
        'dom' => 'DOM',
        'exif' => 'EXIF',
        'ffi' => 'FFI',
        'fileinfo' => 'Fileinfo',
        'ftp' => 'FTP',
        'gd' => 'GD image library',
        'gettext' => 'Gettext',
        'gmp' => 'GMP math',
        'iconv' => 'Iconv',
        'imagick' => 'ImageMagick',
        'imap' => 'IMAP',
        'intl' => 'Internationalization',
        'ioncube' => 'ionCube Loader',
        'ldap' => 'LDAP',
        'mbstring' => 'Multibyte strings',
        'mongodb' => 'MongoDB',
        'mysqli' => 'MySQLi',
        'mysqlnd' => 'MySQL native driver',
        'odbc' => 'ODBC',
        'opcache' => 'OPcache',
        'openssl' => 'OpenSSL',
        'pcntl' => 'Process control',
        'pdo' => 'PDO',
        'pdo_mysql' => 'PDO MySQL',
        'pdo_pgsql' => 'PDO PostgreSQL',
        'pdo_sqlite' => 'PDO SQLite',
        'pgsql' => 'PostgreSQL',
        'posix' => 'POSIX',
        'redis' => 'Redis',
        'soap' => 'SOAP',
        'sockets' => 'Sockets',
        'sodium' => 'Sodium',
        'sqlite3' => 'SQLite 3',
        'ssh2' => 'SSH2',
        'sysvmsg' => 'System V messages',
        'sysvsem' => 'System V semaphores',
        'sysvshm' => 'System V shared memory',
        'xdebug' => 'Xdebug',
        'xml' => 'XML',
        'xmlreader' => 'XMLReader',
        'xmlrpc' => 'XML-RPC',
        'xmlwriter' => 'XMLWriter',
        'xsl' => 'XSL',
        'yaml' => 'YAML',
        'zip' => 'ZIP',
    ];

    /**
     * Modules that give code on a shared site too much power or too much
     * debugging access. The helper refuses them too.
     *
     * @var list<string>
     */
    private const BLOCKED = ['ffi', 'pcntl', 'xdebug'];

    /**
     * @var list<string>
     */
    private const FALLBACK = [
        'bcmath', 'curl', 'dom', 'exif', 'fileinfo', 'gd', 'intl', 'mbstring',
        'mysqli', 'mysqlnd', 'opcache', 'openssl', 'pdo', 'pdo_mysql', 'pdo_sqlite',
        'soap', 'sodium', 'sqlite3', 'xml', 'xmlreader', 'xmlwriter', 'zip',
    ];

    /**
     * Module names that are installed for one PHP version.
     *
     * @return list<string>
     */
    public static function names(string $version): array
    {
        $root = self::root();
        $paths = glob($root.'/'.$version.'/mods-available/*.ini') ?: [];
        $names = [];

        foreach ($paths as $path) {
            $name = basename($path, '.ini');

            if (preg_match(self::NAME_REGEX, $name) === 1 && ! in_array($name, self::BLOCKED, true)) {
                $names[] = $name;
            }
        }

        $names = array_values(array_unique($names));

        if ($names === []) {
            return is_dir($root) ? [] : self::FALLBACK;
        }

        sort($names, SORT_NATURAL);

        return $names;
    }

    public static function supports(string $version, string $name): bool
    {
        return in_array($name, self::names($version), true);
    }

    public static function label(string $name): string
    {
        return self::LABELS[$name] ?? ucfirst(str_replace('_', ' ', $name));
    }

    /**
     * The installed ionCube Loader version, or an empty text when it is missing.
     */
    public static function ioncubeVersion(): string
    {
        $file = '/usr/lib/php/ioncube/VERSION';

        return is_readable($file) ? trim((string) file_get_contents($file)) : '';
    }

    public static function isDefaultEnabled(string $version, string $name): bool
    {
        $root = self::root();
        $versionDir = $root.'/'.$version;

        if (! is_dir($root)) {
            return in_array($name, self::FALLBACK, true);
        }

        if (! is_dir($versionDir)) {
            return false;
        }

        $links = glob($versionDir.'/fpm/conf.d/*-'.$name.'.ini') ?: [];

        return $links !== [];
    }

    /**
     * @return list<array{name: string, label: string, default: bool}>
     */
    public static function details(string $version): array
    {
        $options = [];

        foreach (self::names($version) as $name) {
            $options[] = [
                'name' => $name,
                'label' => self::label($name),
                'default' => self::isDefaultEnabled($version, $name),
            ];
        }

        return $options;
    }

    private static function root(): string
    {
        return rtrim((string) config('panel.php_mods_root', '/etc/php'), '/');
    }
}
