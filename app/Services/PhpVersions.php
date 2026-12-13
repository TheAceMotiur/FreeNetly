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

        $versions = array_values(array_unique(array_filter($versions)));
        sort($versions, SORT_NATURAL);

        // Never offer a version that has no FPM service: the helper would
        // refuse it. Only when this server has no FPM at all, show the default.
        if ($versions === []) {
            return [(string) config('panel.default_php')];
        }

        return $versions;
    }

    public static function supports(string $version): bool
    {
        return in_array($version, self::available(), true);
    }
}
