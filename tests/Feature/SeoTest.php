<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Config;
use Tests\TestCase;

/**
 * Search engine files and head tags: only the public login page is indexable,
 * URLs follow the canonical domain (APP_URL), the game itself is noindex.
 */
class SeoTest extends TestCase
{
    public function testRobotsTxtAllowsOnlyLandingPageAndPointsToCanonicalSitemap(): void
    {
        Config::set('app.url', 'https://ironarmada.xyz');

        $response = $this->get('/robots.txt');

        $response->assertOk();
        $this->assertStringContainsString('text/plain', (string)$response->headers->get('Content-Type'));
        $response->assertSee('Disallow: /', false);
        $response->assertSee('Allow: /login$', false);
        $response->assertSee('Sitemap: https://ironarmada.xyz/sitemap.xml', false);
    }

    public function testSitemapListsCanonicalUrlsRegardlessOfRequestHost(): void
    {
        Config::set('app.url', 'https://ironarmada.xyz');

        $response = $this->get('https://ironarmada.xyz/sitemap.xml');

        $response->assertOk();
        $this->assertStringContainsString('application/xml', (string)$response->headers->get('Content-Type'));
        $xml = simplexml_load_string((string)$response->getContent());
        $this->assertNotFalse($xml);
        $this->assertSame('https://ironarmada.xyz/', (string)$xml->url[0]->loc);
        $this->assertSame('https://ironarmada.xyz/guide', (string)$xml->url[1]->loc);
        $this->assertSame('https://ironarmada.xyz/login', (string)$xml->url[2]->loc);
        $this->assertCount(3, $xml->url);
    }

    public function testCanonicalFallsBackToRequestHostWhenAppUrlIsLocalhost(): void
    {
        Config::set('app.url', 'http://localhost');

        $response = $this->get('https://ironarmada.xyz/sitemap.xml');

        $this->assertStringContainsString('<loc>https://ironarmada.xyz/login</loc>', (string)$response->getContent());
    }

    public function testLoginPageHasTitleDescriptionCanonicalAndOpenGraphTags(): void
    {
        Config::set('app.url', 'https://ironarmada.xyz');

        $response = $this->get('/login');

        $response->assertOk();
        $response->assertSee('<title>Iron Armada: Space Strategy Browser Game</title>', false);
        $response->assertSee('<link rel="canonical" href="https://ironarmada.xyz/login"/>', false);
        $response->assertSee('<meta property="og:image" content="https://ironarmada.xyz/img/iron-armada/og-image.jpg"/>', false);
        $response->assertSee('<meta name="twitter:card" content="summary_large_image"/>', false);
        $response->assertSee('"@type":"VideoGame"', false);
        $response->assertSee('<meta name="robots" content="index,follow"/>', false);
        $this->assertFileExists(public_path('img/iron-armada/og-image.jpg'));
    }
}
