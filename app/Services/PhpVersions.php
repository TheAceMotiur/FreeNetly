<?php

namespace App\Services;

/**
 * PHP versions that have a FPM service on this server.
 */
class PhpVersions
{
    /**
     * @return list<string>
     */
    public static function available(): array
    {
        $paths = glob((string) config('panel.php_versions_glob')) ?: [];
        $versions = [];

        foreach ($paths as $path) {
            $versions[] = basename(dirname(dirname($path)));
        }

        $versions[] = (string) config('panel.default_php');
        $versions = array_values(array_unique(array_filter($versions)));

        sort($versions, SORT_NATURAL);

        return $versions;
    }

    public static function supports(string $version): bool
    {
        return in_array($version, self::available(), true);
    }
}
