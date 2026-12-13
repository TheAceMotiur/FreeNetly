<?php

namespace App\Services;

use App\Models\Website;
use RuntimeException;

/**
 * The per-site Apache rules: redirects, blocked addresses and error pages.
 * The panel stores them and the helper writes the Apache file.
 */
class SiteRules
{
    /** Apache status codes that a redirect may use. */
    public const REDIRECT_CODES = [301, 302, 307, 308];

    /** Error codes that a site may give its own page. */
    public const ERROR_CODES = [400, 401, 403, 404, 410, 429, 500, 502, 503, 504];

    public function __construct(private readonly PanelHelper $helper) {}

    /**
     * Write the Apache file of one site and reload Apache.
     */
    public function apply(Website $website): void
    {
        $arguments = ['site:extras', $website->domain];

        foreach ($website->rules()->orderBy('id')->get() as $rule) {
            $arguments[] = $rule->kind;
            $arguments[] = $rule->path;

            if ($rule->kind === 'redirect') {
                $arguments[] = $rule->target;
                $arguments[] = (string) $rule->code;
            } elseif ($rule->kind === 'error') {
                $arguments[] = (string) $rule->code;
                $arguments[] = $rule->target;
            }
            // A deny rule uses only the path field, which holds the address.
        }

        $this->helper->run(...$arguments);
    }

    /**
     * @throws RuntimeException
     */
    public function add(Website $website, string $kind, string $path, string $target, int $code = 0): void
    {
        $website->rules()->create([
            'kind' => $kind,
            'path' => $path,
            'target' => $target,
            'code' => $code,
        ]);

        try {
            $this->apply($website);
        } catch (RuntimeException $exception) {
            $website->rules()->latest('id')->first()?->delete();
            throw $exception;
        }
    }
}
