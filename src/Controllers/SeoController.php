<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\Url;

/** robots.txt y sitemap.xml: solo las páginas públicas se ofrecen a los buscadores. */
final class SeoController
{
    public function robots(Request $request, array $params): Response
    {
        $body = "User-agent: *\nAllow: /\nDisallow: /card\nDisallow: /barista\nDisallow: /account\nDisallow: /c/\n\nSitemap: " . Url::to('/sitemap.xml') . "\n";
        return new Response($body, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }

    public function sitemap(Request $request, array $params): Response
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (['/', '/login', '/register', '/privacidad'] as $path) {
            $xml .= '  <url><loc>' . htmlspecialchars(Url::to($path), ENT_XML1) . "</loc></url>\n";
        }
        return new Response($xml . '</urlset>' . "\n", 200, ['Content-Type' => 'application/xml; charset=utf-8', 'Cache-Control' => 'public, max-age=3600']);
    }
}
