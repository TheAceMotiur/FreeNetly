<?php

namespace App\Support;

use App\Models\Article;
use App\Models\HostingPlan;
use Illuminate\Support\Str;

/**
 * Schema.org data (JSON-LD) for search engines. Each method returns one
 * schema node; json() wraps a list of nodes in one script block.
 */
class Seo
{
    /**
     * @return array<string, mixed>
     */
    public static function organization(): array
    {
        $business = Tax::business();

        $data = [
            '@type' => 'Organization',
            '@id' => route('home').'#organization',
            'name' => $business['name'],
            'url' => route('home'),
        ];

        if ($business['email'] !== '') {
            $data['email'] = $business['email'];
        }

        if ($business['address'] !== '') {
            $data['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => str_replace("\n", ', ', $business['address']),
            ];
        }

        if ($business['tax_number'] !== '') {
            $data['taxID'] = $business['tax_number'];
        }

        return $data;
    }

    /**
     * @return array<string, mixed>
     */
    public static function website(): array
    {
        return [
            '@type' => 'WebSite',
            '@id' => route('home').'#website',
            'name' => Tax::business()['name'],
            'url' => route('home'),
            'publisher' => ['@id' => route('home').'#organization'],
            'potentialAction' => [
                '@type' => 'SearchAction',
                'target' => route('kb.index').'?q={search_term_string}',
                'query-input' => 'required name=search_term_string',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function product(HostingPlan $plan): array
    {
        return [
            '@type' => 'Product',
            'name' => $plan->name.' hosting',
            'description' => $plan->tagline ?: 'Web hosting plan from '.Tax::business()['name'],
            'brand' => ['@id' => route('home').'#organization'],
            'offers' => [
                '@type' => 'Offer',
                'price' => number_format((float) $plan->price, 2, '.', ''),
                'priceCurrency' => 'USD',
                'availability' => 'https://schema.org/InStock',
                'url' => route('hosting.index'),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function article(Article $article): array
    {
        $description = Str::limit(preg_replace('/\s+/', ' ', (string) $article->body), 200);

        return [
            '@type' => 'Article',
            'headline' => $article->title,
            'description' => $description,
            'datePublished' => $article->created_at?->toAtomString(),
            'dateModified' => ($article->updated_at ?? $article->created_at)?->toAtomString(),
            'mainEntityOfPage' => route('kb.show', $article),
            'author' => ['@id' => route('home').'#organization'],
            'publisher' => ['@id' => route('home').'#organization'],
        ];
    }

    /**
     * @param  list<array{name: string, url: string}>  $items
     * @return array<string, mixed>
     */
    public static function breadcrumbs(array $items): array
    {
        $list = [];
        $position = 1;

        foreach ($items as $item) {
            $list[] = [
                '@type' => 'ListItem',
                'position' => $position++,
                'name' => $item['name'],
                'item' => $item['url'],
            ];
        }

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => $list,
        ];
    }

    /**
     * @param  list<array{q: string, a: string}>  $items
     * @return array<string, mixed>
     */
    public static function faq(array $items): array
    {
        $questions = [];

        foreach ($items as $item) {
            $questions[] = [
                '@type' => 'Question',
                'name' => $item['q'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $item['a'],
                ],
            ];
        }

        return [
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    public static function json(array $nodes): string
    {
        return (string) json_encode(
            ['@context' => 'https://schema.org', '@graph' => $nodes],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );
    }
}
