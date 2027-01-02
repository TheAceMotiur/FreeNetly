<?php

namespace App\Http\Controllers;

use App\Models\Article;
use Illuminate\Http\Response;

/**
 * Search engine files: sitemap.xml and robots.txt.
 */
class SeoController extends Controller
{
    public function robots(): Response
    {
        $lines = [
            'User-agent: *',
            'Allow: /',
            '',
            '# Account, checkout and admin pages',
            'Disallow: /admin',
            'Disallow: /dashboard',
            'Disallow: /profile',
            'Disallow: /invoices',
            'Disallow: /tickets',
            'Disallow: /api-keys',
            'Disallow: /cart',
            'Disallow: /login',
            'Disallow: /register',
            'Disallow: /forgot-password',
            'Disallow: /reset-password',
            'Disallow: /email/verify',
            'Disallow: /domains/checkout',
            'Disallow: /domains/transfer',
            'Disallow: /hosting/',
            'Disallow: /renew/',
            'Disallow: /api/',
            'Disallow: /webhooks/',
            '',
            'Sitemap: '.route('seo.sitemap'),
        ];

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    /**
     * ads.txt for Google AdSense: who may sell ad space on this site.
     */
    public function adsTxt(): Response
    {
        $lines = \App\Support\Ads::adsTxtLines();

        if ($lines === []) {
            abort(404);
        }

        return response(implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    public function sitemap(): Response
    {
        $urls = [];

        $add = function (string $loc, string $changefreq = 'weekly', string $priority = '0.5', ?string $lastmod = null) use (&$urls): void {
            $urls[] = [
                'loc' => $loc,
                'lastmod' => $lastmod,
                'changefreq' => $changefreq,
                'priority' => $priority,
            ];
        };

        $add(route('home'), 'daily', '1.0');
        $add(route('hosting.index'), 'weekly', '0.9');
        $add(route('domains.index'), 'weekly', '0.9');
        $add(route('kb.index'), 'weekly', '0.7');
        $add(route('faq.index'), 'monthly', '0.7');
        $add(route('compare'), 'monthly', '0.8');
        $add(route('showcase.index'), 'daily', '0.6');
        $add(route('status.index'), 'daily', '0.5');
        $add(route('contact.show'), 'monthly', '0.4');

        $articles = Article::where('is_published', true)
            ->orderBy('category')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get(['id', 'slug', 'updated_at']);

        foreach ($articles as $article) {
            $add(route('kb.show', $article), 'monthly', '0.6', $article->updated_at?->toAtomString());
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";

        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.$this->xml($url['loc'])."</loc>\n";

            if ($url['lastmod']) {
                $xml .= '    <lastmod>'.$this->xml($url['lastmod'])."</lastmod>\n";
            }

            $xml .= '    <changefreq>'.$url['changefreq']."</changefreq>\n";
            $xml .= '    <priority>'.$url['priority']."</priority>\n";
            $xml .= "  </url>\n";
        }

        $xml .= '</urlset>'."\n";

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
        ]);
    }

    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
