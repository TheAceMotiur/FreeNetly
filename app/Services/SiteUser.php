<?php

namespace App\Services;

/**
 * Each website gets its own Linux user, named after the domain.
 * The helper script computes the same name, so both sides agree.
 */
class SiteUser
{
    public static function forDomain(string $domain): string
    {
        return 'site_'.substr(sha1(strtolower($domain)), 0, 8);
    }
}
