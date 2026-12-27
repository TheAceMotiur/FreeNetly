<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(): User
    {
        return User::create([
            'name' => 'Seo User',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ]);
    }

    private function makeArticle(string $title, string $slug, bool $published = true, string $body = 'Steps to fix the problem in your account.'): Article
    {
        return Article::create([
            'title' => $title,
            'slug' => $slug,
            'category' => 'Billing',
            'body' => $body,
            'is_published' => $published,
            'sort_order' => 0,
        ]);
    }

    public function test_sitemap_lists_public_pages_and_published_articles_only(): void
    {
        $this->makeArticle('How to pay an invoice', 'how-to-pay-an-invoice');
        $this->makeArticle('Draft secret article', 'draft-secret-article', false);

        $response = $this->get('/sitemap.xml');
        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string) $response->headers->get('Content-Type'));

        $xml = $response->getContent();
        $this->assertStringStartsWith('<?xml version="1.0" encoding="UTF-8"?>', $xml);
        $this->assertStringContainsString('<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', $xml);
        $this->assertStringContainsString('<loc>'.route('home').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('hosting.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('domains.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('kb.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('status.index').'</loc>', $xml);
        $this->assertStringContainsString('<loc>'.route('kb.show', 'how-to-pay-an-invoice').'</loc>', $xml);
        $this->assertStringContainsString('<lastmod>', $xml);

        // Draft articles and private pages never go in the sitemap.
        $this->assertStringNotContainsString('draft-secret-article', $xml);
        $this->assertStringNotContainsString('/admin', $xml);
        $this->assertStringNotContainsString('/dashboard', $xml);

        // The XML is valid.
        $this->assertNotFalse(simplexml_load_string($xml));
    }

    public function test_robots_txt_blocks_private_pages_and_points_to_the_sitemap(): void
    {
        $response = $this->get('/robots.txt');
        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string) $response->headers->get('Content-Type'));

        $text = $response->getContent();
        $this->assertStringContainsString("User-agent: *\nAllow: /", $text);
        $this->assertStringContainsString("Disallow: /admin\n", $text);
        $this->assertStringContainsString("Disallow: /dashboard\n", $text);
        $this->assertStringContainsString("Disallow: /api/\n", $text);
        $this->assertStringContainsString('Sitemap: '.route('seo.sitemap'), $text);

        // No static file hides the dynamic rules.
        $this->assertFileDoesNotExist(public_path('robots.txt'));
    }

    public function test_share_tags_on_public_pages_and_noindex_on_private_pages(): void
    {
        $article = $this->makeArticle('How to pay an invoice', 'how-to-pay-an-invoice', true, 'Open the invoice page and press Pay. We send a receipt by email.');

        // On a local host the URL normalizer makes links relative; check the paths.
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="index, follow">', false)
            ->assertSee('<link rel="canonical" href="/">', false)
            ->assertSee('<meta property="og:title" content="', false)
            ->assertSee('<meta property="og:type" content="website">', false)
            ->assertSee('<meta property="og:description" content="', false)
            ->assertSee('<meta property="og:url" content="/">', false)
            ->assertSee('<meta name="twitter:card" content="summary">', false)
            ->assertSee('<meta name="twitter:title" content="', false)
            ->assertDontSee('property="og:image"', false);

        // Help article has its own description, canonical link and "article" type.
        $this->get(route('kb.show', $article))
            ->assertOk()
            ->assertSee('<meta name="description" content="Open the invoice page and press Pay.', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<link rel="canonical" href="/help/how-to-pay-an-invoice">', false)
            ->assertSee('Open the invoice page and press Pay.', false);

        // Login and account pages ask search engines to stay out.
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        $this->actingAs($this->makeUser());
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
        $this->get(route('invoices.index'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false);
    }
}
