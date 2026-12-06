<?php

namespace App\Http\Controllers;

use App\Models\Restaurant;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Release 4 (I20): the sitemap that tells Google which pages exist.
 * Lists the public pages and one page per active restaurant. Rebuilt at most once an hour.
 */
class SitemapController extends Controller
{
    private const STATIC_PAGES = [
        'customer/index.html',
        'customer/restaurants.html',
        'customer/about.html',
        'customer/contact.html',
        'customer/privacy.html',
        'customer/terms.html',
        'restaurant/business.html',
    ];

    public function index(): Response
    {
        $xml = Cache::remember('sitemap_xml', now()->addHour(), fn () => $this->build());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function build(): string
    {
        $base = rtrim((string) config('app.frontend_url', 'https://venyo.site'), '/');

        $urls = [];
        foreach (self::STATIC_PAGES as $page) {
            $urls[] = ['loc' => "{$base}/{$page}", 'lastmod' => null];
        }

        Restaurant::where('is_active', true)
            ->whereNotNull('slug')
            ->orderBy('id')
            ->get(['slug', 'updated_at'])
            ->each(function ($restaurant) use (&$urls, $base) {
                $urls[] = [
                    'loc' => "{$base}/customer/restaurant-details.html?slug=" . rawurlencode($restaurant->slug),
                    'lastmod' => optional($restaurant->updated_at)->toDateString(),
                ];
            });

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($urls as $u) {
            $xml .= "  <url><loc>" . htmlspecialchars($u['loc'], ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>";
            if ($u['lastmod']) {
                $xml .= "<lastmod>{$u['lastmod']}</lastmod>";
            }
            $xml .= "</url>\n";
        }

        return $xml . '</urlset>' . "\n";
    }
}
