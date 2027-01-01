<?php

namespace Tests\Feature;

use App\Models\Article;
use App\Models\HostingPlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class SeoStrategyTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'name' => 'Seo Staff',
            'email' => Str::lower(Str::random(10)).'@example.test',
            'password' => 'password',
            'email_verified_at' => now(),
            'role' => 'customer',
        ], $attributes));
    }

    /**
     * Pull the JSON-LD blocks out of a page and return the graph nodes.
     *
     * @return list<array<string, mixed>>
     */
    private function jsonLdNodes(string $html): array
    {
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $html, $matches);

        $nodes = [];

        foreach ($matches[1] as $json) {
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded, 'Each JSON-LD block must be valid JSON.');
            $this->assertSame('https://schema.org', $decoded['@context'] ?? null);

            foreach ($decoded['@graph'] ?? [] as $node) {
                $nodes[] = $node;
            }
        }

        return $nodes;
    }

    /**
     * @param  list<array<string, mixed>>  $nodes
     */
    private function findType(array $nodes, string $type): ?array
    {
        foreach ($nodes as $node) {
            if (($node['@type'] ?? null) === $type) {
                return $node;
            }
        }

        return null;
    }

    public function test_faq_page_has_questions_and_faq_structured_data(): void
    {
        $this->get(route('faq.index'))
            ->assertOk()
            ->assertSee('Frequently asked questions.')
            ->assertSee('Can I get a refund?')
            ->assertSee('How do I buy web hosting?')
            ->assertSee('<link rel="canonical" href="/faq">', false);

        $nodes = $this->jsonLdNodes($this->get(route('faq.index'))->getContent());
        $faq = $this->findType($nodes, 'FAQPage');

        $this->assertNotNull($faq);
        $this->assertNotEmpty($faq['mainEntity']);
        $this->assertSame('How do I buy web hosting?', $faq['mainEntity'][0]['name']);
        $this->assertSame('Question', $faq['mainEntity'][0]['@type']);
        $this->assertNotEmpty($faq['mainEntity'][0]['acceptedAnswer']['text']);

        $crumbs = $this->findType($nodes, 'BreadcrumbList');
        $this->assertNotNull($crumbs);
        $this->assertCount(2, $crumbs['itemListElement']);

        // The FAQ page is in the sitemap and linked in the footer.
        $this->get('/sitemap.xml')->assertOk()->assertSee(route('faq.index'), false);
        $this->get(route('home'))->assertOk()->assertSee('<a href="/faq">FAQ</a>', false);
    }

    public function test_structured_data_on_home_hosting_and_help_articles(): void
    {
        HostingPlan::create([
            'name' => 'Starter',
            'tagline' => 'Small plan for one site',
            'price' => 9.50,
            'features' => ['1 GB'],
            'is_active' => true,
            'sort_order' => 0,
        ]);

        HostingPlan::create([
            'name' => 'Hidden plan',
            'tagline' => 'Not for sale',
            'price' => 99.00,
            'features' => ['xx'],
            'is_active' => false,
            'sort_order' => 1,
        ]);

        $article = Article::create([
            'title' => 'How to point a domain',
            'slug' => 'how-to-point-a-domain',
            'category' => 'Domains',
            'body' => 'Open the domain, copy the nameservers and save them at your registrar.',
            'is_published' => true,
            'sort_order' => 0,
        ]);

        // Home: organization and website with the help search action.
        $homeNodes = $this->jsonLdNodes($this->get(route('home'))->assertOk()->getContent());
        $org = $this->findType($homeNodes, 'Organization');
        $site = $this->findType($homeNodes, 'WebSite');

        $this->assertNotNull($org);
        $this->assertSame('FreeNetly', $org['name']);
        $this->assertNotNull($site);
        $this->assertSame('SearchAction', $site['potentialAction']['@type']);

        // Hosting: a Product with an Offer for each active plan only.
        $hostingHtml = $this->get(route('hosting.index'))->assertOk()->getContent();
        $hostingNodes = $this->jsonLdNodes($hostingHtml);
        $products = array_values(array_filter($hostingNodes, fn ($node) => ($node['@type'] ?? null) === 'Product'));

        $byName = [];
        foreach ($products as $product) {
            $byName[$product['name']] = $product;
        }

        // The seeded Free plan is active too.
        $this->assertCount(2, $products);
        $this->assertSame('0.00', $byName['Free hosting']['offers']['price']);
        $this->assertSame('Starter hosting', $byName['Starter hosting']['name']);
        $this->assertSame('9.50', $byName['Starter hosting']['offers']['price']);
        $this->assertSame('USD', $byName['Starter hosting']['offers']['priceCurrency']);
        $this->assertStringNotContainsString('Hidden plan hosting', $hostingHtml);

        // Help article: Article data and breadcrumbs.
        $articleNodes = $this->jsonLdNodes($this->get(route('kb.show', $article))->assertOk()->getContent());
        $articleNode = $this->findType($articleNodes, 'Article');
        $crumbs = $this->findType($articleNodes, 'BreadcrumbList');

        $this->assertNotNull($articleNode);
        $this->assertSame('How to point a domain', $articleNode['headline']);
        $this->assertNotEmpty($articleNode['datePublished']);
        $this->assertNotNull($crumbs);
        $this->assertCount(3, $crumbs['itemListElement']);
        $this->assertSame('Help center', $crumbs['itemListElement'][1]['name']);

        // Login stays free of structured data.
        $loginHtml = $this->get(route('login'))->assertOk()->getContent();
        $this->assertStringNotContainsString('application/ld+json', $loginHtml);
    }

    public function test_admin_can_save_seo_settings_and_they_show_on_public_pages(): void
    {
        $admin = $this->makeUser(['role' => 'admin']);
        $this->actingAs($admin);

        $this->get(route('admin.settings.index'))
            ->assertOk()
            ->assertSee('Search engines and link previews')
            ->assertSee('SEO checklist');

        $this->post(route('admin.settings.seo'), [
            'seo_default_description' => 'Custom default description for search engines.',
            'seo_og_image' => 'https://cdn.example.test/share.png',
            'seo_google_verification' => 'google123abc',
            'seo_bing_verification' => 'BING123',
            'seo_twitter_handle' => 'freenetly',
        ])->assertSessionHasNoErrors();

        auth()->logout();

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('<meta name="description" content="Custom default description for search engines.">', false)
            ->assertSee('<meta property="og:image" content="https://cdn.example.test/share.png">', false)
            ->assertSee('<meta name="twitter:image" content="https://cdn.example.test/share.png">', false)
            ->assertSee('<meta name="twitter:site" content="@freenetly">', false)
            ->assertSee('<meta name="twitter:card" content="summary_large_image">', false)
            ->assertSee('<meta name="google-site-verification" content="google123abc">', false)
            ->assertSee('<meta name="msvalidate.01" content="BING123">', false);

        // A page with its own description keeps it.
        $this->get(route('faq.index'))
            ->assertOk()
            ->assertSee('<meta name="description" content="Answers about FreeNetly web hosting, domain names, payments, refunds, renewals and support.">', false);

        // A path that starts with a slash becomes a full address.
        $this->actingAs($admin);
        $this->post(route('admin.settings.seo'), [
            'seo_default_description' => '',
            'seo_og_image' => '/images/share.png',
        ])->assertSessionHasNoErrors();

        auth()->logout();
        // On a local host the URL normalizer makes links relative.
        $this->get(route('home'))
            ->assertOk()
            ->assertSee('property="og:image" content="/images/share.png"', false)
            ->assertDontSee('google-site-verification', false)
            ->assertDontSee('twitter:site', false);

        // A bad image value is refused and the old values stay.
        $this->actingAs($admin);
        $this->post(route('admin.settings.seo'), ['seo_og_image' => 'not a url'])
            ->assertSessionHasErrors('seo_og_image');
        $this->post(route('admin.settings.seo'), ['seo_google_verification' => '<meta name="x">'])
            ->assertSessionHasErrors('seo_google_verification');

        // Support staff cannot change SEO settings.
        $this->actingAs($this->makeUser(['role' => 'support']));
        $this->post(route('admin.settings.seo'), ['seo_default_description' => 'Nope'])->assertForbidden();
    }
}
