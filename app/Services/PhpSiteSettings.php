<?php

namespace App\Services;

use App\Models\Website;
use Illuminate\Validation\ValidationException;

/**
 * The PHP values a site may change, written to a .user.ini file in its folder.
 */
class PhpSiteSettings
{
    /**
     * @var array<string, string>
     */
    public const KEYS = [
        'memory_limit' => '/^\d+[KMG]?$/',
        'upload_max_filesize' => '/^\d+[KMG]?$/',
        'post_max_size' => '/^\d+[KMG]?$/',
        'max_execution_time' => '/^\d{1,4}$/',
        'max_input_vars' => '/^\d{1,5}$/',
    ];

    public function __construct(private readonly WebsiteFileService $files) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function save(Website $website, array $values): string
    {
        $lines = [];

        foreach (self::KEYS as $key => $pattern) {
            $value = $values[$key] ?? null;

            if ($value === null || $value === '') {
                continue;
            }

            $value = (string) $value;

            if (preg_match($pattern, $value) !== 1) {
                throw ValidationException::withMessages([$key => 'Use a value such as 256M or 300.']);
            }

            $lines[] = $key.' = '.$value;
        }

        $root = $this->files->root($website);
        $path = rtrim($root, '/').'/.user.ini';
        file_put_contents($path, implode("\n", $lines)."\n");

        $website->update(['php_settings' => $values]);

        return $path;
    }
}
