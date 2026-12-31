<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Product;
use App\Models\Setting;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

class SeoController extends Controller
{
    /**
     * Generate a dynamic, cached XML sitemap with image metadata for Google/Bing indexing.
     */
    public function sitemap(): Response
    {
        $xml = Cache::remember('sitemap_xml_v1', 3600, function () {
            $comboEnabled = Setting::get('custom_combo_enabled', '1') === '1';

            $lines = [];
            $lines[] = '<?xml version="1.0" encoding="UTF-8"?>';
            $lines[] = '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">';

            $addUrl = function (string $loc, ?string $lastmod = null, string $changefreq = 'weekly', string $priority = '0.7', ?array $image = null) use (&$lines) {
                $lines[] = '  <url>';
                $lines[] = '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</loc>';
                if ($lastmod) {
                    $lines[] = '    <lastmod>' . $lastmod . '</lastmod>';
                }
                $lines[] = '    <changefreq>' . $changefreq . '</changefreq>';
                $lines[] = '    <priority>' . $priority . '</priority>';
                if ($image && !empty($image['loc'])) {
                    $lines[] = '    <image:image>';
                    $lines[] = '      <image:loc>' . htmlspecialchars($image['loc'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</image:loc>';
                    if (!empty($image['title'])) {
                        $lines[] = '      <image:title>' . htmlspecialchars($image['title'], ENT_XML1 | ENT_COMPAT, 'UTF-8') . '</image:title>';
                    }
                    $lines[] = '    </image:image>';
                }
                $lines[] = '  </url>';
            };

            $now = now()->toAtomString();
            $addUrl(route('home'), $now, 'daily', '1.0');
            $addUrl(route('shop'), $now, 'daily', '0.9');
            $addUrl(route('offers.index'), $now, 'daily', '0.9');

            if ($comboEnabled) {
                $addUrl(route('custom-combo.index'), $now, 'weekly', '0.9');
            }

            foreach (['faq', 'contact', 'shipping.policy', 'return.policy', 'privacy.policy'] as $staticRoute) {
                $addUrl(route($staticRoute), null, 'monthly', '0.5');
            }

            $categories = Category::active()
                ->whereHas('products', fn($q) => $q->active()->inStock())
                ->orderBy('name')
                ->get(['slug', 'updated_at']);
            foreach ($categories as $category) {
                $addUrl(
                    route('shop', ['category' => $category->slug]),
                    $category->updated_at?->toAtomString(),
                    'weekly',
                    '0.8'
                );
            }

            $products = Product::active()
                ->orderBy('sort_order', 'asc')
                ->orderBy('id', 'asc')
                ->get(['name', 'slug', 'image', 'updated_at']);

            foreach ($products as $product) {
                $imageData = null;
                if (!empty($product->image)) {
                    $imageData = [
                        'loc' => asset('uploads/' . $product->image),
                        'title' => $product->name,
                    ];
                }
                $addUrl(
                    route('product.show', $product->slug),
                    $product->updated_at?->toAtomString(),
                    'weekly',
                    '0.85',
                    $imageData
                );
            }

            $lines[] = '</urlset>';

            return implode("\n", $lines);
        });

        return response($xml, 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
