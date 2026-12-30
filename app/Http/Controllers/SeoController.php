<?php

namespace OGame\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Serves robots.txt and sitemap.xml for search engines.
 *
 * Only the public landing/login page is meant to be indexed. Everything inside the game
 * (and the signed share links for battle reports) is excluded. URLs are built from the
 * canonical domain (APP_URL) so the game can be served on more than one domain without
 * search engines indexing the duplicates.
 */
class SeoController extends Controller
{
    /**
     * Canonical base URL without trailing slash. Falls back to the current request host
     * when APP_URL is unset or still the localhost default.
     */
    public static function canonicalBase(Request $request): string
    {
        $configured = rtrim((string)config('app.url'), '/');
        $host = (string)parse_url($configured, PHP_URL_HOST);
        if ($configured === '' || $host === '' || in_array($host, ['localhost', '127.0.0.1'], true)) {
            return rtrim($request->getSchemeAndHttpHost(), '/');
        }

        return $configured;
    }

    public function robots(Request $request): Response
    {
        $base = self::canonicalBase($request);

        // Allow-list approach: block everything, then open the landing page and the static
        // assets crawlers need to render it. Google picks the most specific matching rule.
        $lines = [
            'User-agent: *',
            'Allow: /$',
            'Allow: /login$',
            'Allow: /guide$',
            'Allow: /build/',
            'Allow: /img/',
            'Allow: /fonts/',
            'Allow: /favicon.ico',
            'Allow: /manifest.webmanifest',
            'Disallow: /',
            '',
            'Sitemap: ' . $base . '/sitemap.xml',
            '',
        ];

        return response(implode("\n", $lines), 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    public function sitemap(Request $request): Response
    {
        $base = self::canonicalBase($request);

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n"
            . '  <url><loc>' . e($base . '/') . '</loc><changefreq>weekly</changefreq><priority>1.0</priority></url>' . "\n"
            . '  <url><loc>' . e($base . '/guide') . '</loc><changefreq>weekly</changefreq><priority>0.8</priority></url>' . "\n"
            . '  <url><loc>' . e($base . '/login') . '</loc><changefreq>monthly</changefreq><priority>0.5</priority></url>' . "\n"
            . '</urlset>' . "\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
