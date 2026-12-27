<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Category;
use App\Services\ProductFilterMetadataService;
use App\Services\ProductSimilarityService;
use Illuminate\Http\Request;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::active()->inStock()->with('category');

        if ($request->filled('category')) {
            $categorySlug = trim((string) $request->category);
            if (!Category::active()->where('slug', $categorySlug)->exists()) {
                abort(404);
            }
            $query->whereHas('category', fn($q) => $q->where('slug', $categorySlug));
        }

        $searchEventId = null;
        if ($request->filled('search')) {
            $search = trim((string) $request->search);
            if ($search !== '') {
                $searchEventId = 'srch_' . bin2hex(random_bytes(6));
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('name_bn', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%")
                        ->orWhere('scent_notes', 'like', "%{$search}%")
                        ->orWhere('fragrance_family', 'like', "%{$search}%")
                        ->orWhere('occasion', 'like', "%{$search}%")
                        ->orWhere('gender', 'like', "%{$search}%")
                        ->orWhere('bottle_size', 'like', "%{$search}%")
                        ->orWhereHas('category', fn($c) => $c->where('name', 'like', "%{$search}%"));
                });
                if (!$request->ajax() && !$request->boolean('live')) {
                    \App\Jobs\SendFacebookCapiEvent::send('Search', ['search_string' => $search], [], $searchEventId);
                }
            }
        }

        if ($request->filled('gender')) {
            $gender = strtolower(trim((string) $request->gender));
            if (in_array($gender, ['male', 'female', 'unisex'], true)) {
                $query->where('gender', $gender);
            }
        }

        if ($request->filled('size')) {
            $size = strtolower(trim((string) $request->size));
            $query->where('bottle_size', $size);
        }

        if ($request->filled('family')) {
            $families = is_array($request->family) ? $request->family : [$request->family];
            $families = array_values(array_filter(array_map('trim', $families)));
            if (!empty($families)) {
                $query->where(function ($q) use ($families) {
                    foreach ($families as $fam) {
                        $q->orWhere('fragrance_family', 'like', "%{$fam}%");
                    }
                });
            }
        }

        if ($request->filled('note')) {
            $notes = is_array($request->note) ? $request->note : [$request->note];
            $notes = array_values(array_filter(array_map('trim', $notes)));
            if (!empty($notes)) {
                $query->where(function ($q) use ($notes) {
                    foreach ($notes as $note) {
                        $q->orWhere('scent_notes', 'like', "%{$note}%")
                          ->orWhere('description', 'like', "%{$note}%");
                    }
                });
            }
        }

        if ($request->filled('occasion')) {
            $occasions = is_array($request->occasion) ? $request->occasion : [$request->occasion];
            $occasions = array_values(array_filter(array_map('trim', $occasions)));
            if (!empty($occasions)) {
                $query->where(function ($q) use ($occasions) {
                    foreach ($occasions as $occ) {
                        $q->orWhere('occasion', 'like', "%{$occ}%");
                    }
                });
            }
        }

        if ($request->boolean('on_sale')) {
            $query->whereNotNull('sale_price')->whereColumn('sale_price', '<', 'price');
        }

        if ($request->filled('min_price') && is_numeric($request->min_price)) {
            $minPrice = (float) $request->min_price;
            $query->whereRaw('COALESCE(sale_price, price) >= ?', [$minPrice]);
        }

        if ($request->filled('max_price') && is_numeric($request->max_price)) {
            $maxPrice = (float) $request->max_price;
            $query->whereRaw('COALESCE(sale_price, price) <= ?', [$maxPrice]);
        }

        $sort = $request->get('sort', 'latest');
        $query = match ($sort) {
            'price_low' => $query->orderByRaw('COALESCE(sale_price, price) ASC'),
            'price_high' => $query->orderByRaw('COALESCE(sale_price, price) DESC'),
            'discount' => $query->orderByRaw('CASE WHEN sale_price IS NOT NULL AND price > 0 THEN (price - sale_price) / price ELSE 0 END DESC'),
            'newest' => $query->orderBy('created_at', 'desc'),
            'name' => $query->orderBy('name', 'asc'),
            default => $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc'),
        };

        $products = $query->paginate(12)->withQueryString();
        $categories = Category::active()->withCount(['products' => fn($q) => $q->active()->inStock()])->get();

        $filterOptions = [
            'genders' => ProductFilterMetadataService::GENDERS,
            'families' => ProductFilterMetadataService::FRAGRANCE_FAMILIES,
            'notes' => ProductFilterMetadataService::POPULAR_NOTES,
            'occasions' => ProductFilterMetadataService::OCCASIONS,
            'sizes' => ProductFilterMetadataService::BOTTLE_SIZES,
        ];

        return view('shop', compact('products', 'categories', 'searchEventId', 'filterOptions'));
    }

    public function show($slug, ProductSimilarityService $similarityService)
    {
        $product = Product::where('slug', $slug)->active()->with([
            'category',
            'comboItems.category',
            'reviews' => function ($q) {
                $q->where('is_approved', true)->latest();
            }
        ])->firstOrFail();

        $relatedProducts = $similarityService->getSimilarProducts($product, 8);

        // Find sibling bottle sizes for single perfumes (e.g. 5ml / 6ml / 15ml / 30ml)
        $sizeVariants = collect();
        $isComboLike = ($product->comboItems && $product->comboItems->count() > 0)
            || preg_match('/\b(combo|pack|collection|pcs|pis|set)\b/i', (string) $product->name);

        // Preferred: stable perfume_name + gender grouping (works with SEO titles)
        if (!$isComboLike && !empty($product->perfume_name)) {
            $siblings = Product::active()
                ->where('perfume_name', $product->perfume_name)
                ->when(!empty($product->gender), fn ($q) => $q->where('gender', $product->gender))
                ->get();

            $byMl = [];
            foreach ($siblings as $sib) {
                $mlNum = (int) preg_replace('/\D+/', '', (string) ($sib->bottle_size ?: $sib->ml_label));
                if ($mlNum <= 0) {
                    continue;
                }
                if (!isset($byMl[$mlNum]) || $sib->id === $product->id) {
                    $sib->setAttribute('parsed_ml', $mlNum);
                    $byMl[$mlNum] = $sib;
                }
            }
            ksort($byMl, SORT_NUMERIC);
            if (count($byMl) > 1) {
                $sizeVariants = collect(array_values($byMl));
            }
        } elseif (!$isComboLike && preg_match('/^(.*?)\s*[-–—(]?\s*(\d+)\s*ml\s*\)?$/iu', trim((string) $product->name), $m)) {
            $baseName = trim($m[1], " \t\n\r\0\x0B-–—");
            if ($baseName !== '' && mb_strlen($baseName) >= 2) {
                $candidates = Product::active()
                    ->where('name', 'like', $baseName . '%')
                    ->get();

                $matchedByMl = [];
                foreach ($candidates as $cand) {
                    if (preg_match('/\b(combo|pack|collection|pcs|pis|set)\b/i', (string) $cand->name)) {
                        continue;
                    }
                    if (!preg_match('/^(.*?)\s*[-–—(]?\s*(\d+)\s*ml\s*\)?$/iu', trim((string) $cand->name), $cm)) {
                        continue;
                    }
                    $candBase = trim($cm[1], " \t\n\r\0\x0B-–—");
                    if (mb_strtolower($candBase) !== mb_strtolower($baseName)) {
                        continue;
                    }
                    if (!empty($product->gender) && !empty($cand->gender) && $cand->gender !== $product->gender) {
                        continue;
                    }
                    $mlNum = (int) $cm[2];
                    if ($mlNum <= 0) {
                        continue;
                    }
                    if (!isset($matchedByMl[$mlNum]) || $cand->id === $product->id) {
                        $cand->setAttribute('parsed_ml', $mlNum);
                        $matchedByMl[$mlNum] = $cand;
                    }
                }
                ksort($matchedByMl, SORT_NUMERIC);
                if (count($matchedByMl) > 1) {
                    $sizeVariants = collect(array_values($matchedByMl));
                }
            }
        }

        $freeDeliveryThreshold = (float) (\App\Models\Setting::get('free_delivery_threshold') ?? 0);

        $randomScreenshotOrder = \App\Models\Setting::get('screenshot_reviews_random_order', '0') === '1';
        $screenshotQuery = \App\Models\ReviewScreenshot::active();
        $screenshotReviews = $randomScreenshotOrder
            ? $screenshotQuery->inRandomOrder()->get()
            : $screenshotQuery->ordered()->get();

        $eventId = 'vc_' . $product->id . '_' . bin2hex(random_bytes(6));

        $unitPrice = (float) ($product->sale_price ?? $product->price);
        \App\Jobs\SendFacebookCapiEvent::send('ViewContent', [
            'content_name' => $product->name,
            'content_category' => $product->category?->name,
            'content_ids' => [(string) $product->id],
            'contents' => [
                [
                    'id' => (string) $product->id,
                    'quantity' => 1,
                    'item_price' => $unitPrice,
                ],
            ],
            'content_type' => 'product',
            'value' => $unitPrice,
            'currency' => 'BDT'
        ], [], $eventId);

        return view('product', compact('product', 'relatedProducts', 'eventId', 'screenshotReviews', 'sizeVariants', 'freeDeliveryThreshold'));
    }

    public function liveSearch(Request $request)
    {
        $q = trim($request->get('q', ''));
        $categorySlug = $request->get('category', '');

        if (empty($q) && empty($categorySlug)) {
            return response()->json(['results' => []]);
        }

        $query = Product::active()->with('category');

        if (!empty($categorySlug)) {
            $query->whereHas('category', fn($catQuery) => $catQuery->where('slug', $categorySlug));
        }

        if (!empty($q)) {
            $query->where(function ($sub) use ($q) {
                $sub->where('name', 'like', "%{$q}%")
                    ->orWhere('name_bn', 'like', "%{$q}%")
                    ->orWhere('description', 'like', "%{$q}%")
                    ->orWhere('scent_notes', 'like', "%{$q}%")
                    ->orWhere('fragrance_family', 'like', "%{$q}%")
                    ->orWhere('occasion', 'like', "%{$q}%")
                    ->orWhere('gender', 'like', "%{$q}%")
                    ->orWhere('bottle_size', 'like', "%{$q}%")
                    ->orWhereHas('category', fn($c) => $c->where('name', 'like', "%{$q}%"));
            });
        }

        $products = $query->orderBy('sort_order', 'asc')->orderBy('id', 'asc')->take(10)->get();

        $results = $products->map(function ($product) {
            return [
                'id' => $product->id,
                'name' => $product->translated_name,
                'slug' => $product->slug,
                'url' => route('product.show', $product->slug),
                'price' => '৳' . number_format($product->display_price, 2),
                'original_price' => $product->isOnSale() ? '৳' . number_format($product->price, 2) : null,
                'discount_percent' => $product->isOnSale() ? $product->discount_percent : null,
                'image_url' => $product->image ? asset('uploads/' . $product->image) : null,
                'category_name' => $product->category ? $product->category->translated_name : 'General',
                'gender_label' => $product->gender_label,
                'ml_label' => $product->ml_label,
                'scent_notes' => $product->scent_notes ? \Illuminate\Support\Str::limit($product->scent_notes, 60) : null,
                'in_stock' => $product->isInStock(),
            ];
        });

        return response()->json(['results' => $results]);
    }

    public function pingVisitorLog(Request $request)
    {
        $ip = \App\Jobs\SendFacebookCapiEvent::resolveClientIp($request) ?? $request->ip();
        $sessionId = $request->hasSession() ? $request->session()->getId() : null;
        $duration = max(1, min(120, (int) $request->input('duration', 15)));
        $scrollDepth = max(0, min(100, (int) $request->input('scroll_depth', 0)));

        $query = \App\Models\VisitorLog::where('visited_at', '>=', now()->subMinutes(30));
        if (!empty($sessionId) && \Illuminate\Support\Facades\Schema::hasColumn('visitor_logs', 'session_id')) {
            $query->where(function ($q) use ($sessionId, $ip) {
                $q->where('session_id', $sessionId)->orWhere('ip_address', $ip);
            });
        } else {
            $query->where('ip_address', $ip);
        }

        $latestLog = $query->latest('visited_at')->first();

        if ($latestLog) {
            $latestLog->duration_seconds = ((int) $latestLog->duration_seconds) + $duration;
            if (\Illuminate\Support\Facades\Schema::hasColumn('visitor_logs', 'max_scroll_depth')) {
                $latestLog->max_scroll_depth = max((int) ($latestLog->max_scroll_depth ?? 0), $scrollDepth);
            }
            $latestLog->save();

            return response()->json([
                'success' => true,
                'total_seconds' => $latestLog->duration_seconds,
                'max_scroll_depth' => $latestLog->max_scroll_depth ?? 0,
            ]);
        }

        return response()->json(['success' => false], 404);
    }

    public function facebookCatalogFeed()
    {
        // Follow Product Organizer serials from Admin Panel (Serial #1 appears first in feed)
        $products = Product::active()
            ->with('category')
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();
        $settings = \Illuminate\Support\Facades\Cache::remember('site_settings', 60 * 24, function () {
            return \App\Models\Setting::pluck('value', 'key')->toArray();
        });
        $siteName = $settings['site_name'] ?? 'LUXE Perfumes';
        $siteUrl = config('app.url');

        $xml = new \SimpleXMLElement('<?xml version="1.0" encoding="UTF-8"?><rss version="2.0" xmlns:g="http://base.google.com/ns/1.0"></rss>');
        $channel = $xml->addChild('channel');
        $channel->addChild('title', htmlspecialchars($siteName));
        $channel->addChild('link', htmlspecialchars($siteUrl));
        $channel->addChild('description', htmlspecialchars($siteName . ' Product Catalog Feed for Meta Commerce Manager'));

        foreach ($products as $product) {
            $item = $channel->addChild('item');

            // Standard Product ID (matches Content ID in Facebook Commerce & Pixel content_ids)
            $item->addChild('g:id', (string) $product->id, 'http://base.google.com/ns/1.0');
            $item->addChild('g:title', htmlspecialchars((string) $product->name, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
            $desc = strip_tags((string) ($product->description ?? $product->name));
            $item->addChild('g:description', htmlspecialchars(mb_substr($desc, 0, 5000, 'UTF-8'), ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
            $item->addChild('g:link', htmlspecialchars(route('product.show', $product->slug), ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');

            $imgUrl = $product->image ? asset('uploads/' . $product->image) : asset('images/placeholder.jpg');
            $item->addChild('g:image_link', htmlspecialchars($imgUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
            $item->addChild('g:brand', htmlspecialchars($siteName, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
            $item->addChild('g:condition', 'new', 'http://base.google.com/ns/1.0');
            $item->addChild('g:availability', $product->isInStock() ? 'in stock' : 'out of stock', 'http://base.google.com/ns/1.0');
            $item->addChild('g:price', number_format((float) $product->price, 2, '.', '') . ' BDT', 'http://base.google.com/ns/1.0');

            if ($product->isOnSale()) {
                $item->addChild('g:sale_price', number_format((float) $product->sale_price, 2, '.', '') . ' BDT', 'http://base.google.com/ns/1.0');
            }

            if ($product->category) {
                $item->addChild('g:product_type', htmlspecialchars((string) $product->category->name, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
            }
        }

        return response($xml->asXML(), 200, [
            'Content-Type' => 'application/xml; charset=utf-8'
        ]);
    }

    /**
     * Google Merchant Center RSS 2.0 XML Product Feed (/google-merchant-feed.xml).
     * Ready for Google Merchant Center Next -> Add product source -> Enter a link to your file.
     */
    public function googleMerchantFeed()
    {
        $products = Product::active()
            ->with(['category', 'comboItems'])
            ->orderBy('sort_order', 'asc')
            ->orderBy('id', 'asc')
            ->get();

        $settings = \Illuminate\Support\Facades\Cache::remember('site_settings', 60 * 24, function () {
            return \App\Models\Setting::pluck('value', 'key')->toArray();
        });

        $siteName = !empty($settings['site_name']) ? trim((string) $settings['site_name']) : 'Nawarika';
        $siteUrl = rtrim((string) config('app.url'), '/');
        $globalDelivery = (float) ($settings['global_delivery_charge'] ?? 70);
        $skuPrefix = !empty($settings['product_id_prefix']) ? trim((string) $settings['product_id_prefix']) : 'NAWARIKA';

        $gNs = 'http://base.google.com/ns/1.0';
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $rss = $dom->createElement('rss');
        $rss->setAttribute('version', '2.0');
        $rss->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:g', $gNs);
        $dom->appendChild($rss);

        $channel = $dom->createElement('channel');
        $rss->appendChild($channel);

        $cleanXmlText = static function (?string $text): string {
            $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $text);
            return trim((string) $cleaned);
        };

        $addChildText = static function (\DOMElement $parent, string $name, string $value) use ($dom, $cleanXmlText): \DOMElement {
            $el = $dom->createElement($name);
            $el->appendChild($dom->createTextNode($cleanXmlText($value)));
            $parent->appendChild($el);
            return $el;
        };

        $addG = static function (\DOMElement $parent, string $name, string $value) use ($dom, $gNs, $cleanXmlText): \DOMElement {
            $el = $dom->createElementNS($gNs, 'g:' . $name);
            $el->appendChild($dom->createTextNode($cleanXmlText($value)));
            $parent->appendChild($el);
            return $el;
        };

        $addChildText($channel, 'title', $siteName . ' Product Feed');
        $addChildText($channel, 'link', $siteUrl);
        $addChildText($channel, 'description', $siteName . ' Google Merchant Center Product Catalog Feed');

        $saleValidUntil = now()->addYear()->endOfDay()->toIso8601String();

        foreach ($products as $product) {
            $item = $dom->createElement('item');
            $channel->appendChild($item);

            $title = mb_substr(preg_replace('/\s+/u', ' ', trim((string) $product->name)), 0, 150, 'UTF-8');
            $rawDesc = strip_tags((string) ($product->description ?: $product->name));
            $desc = mb_substr(trim((string) preg_replace("/\r\n|\r/", "\n", $rawDesc)), 0, 5000, 'UTF-8');
            $productUrl = route('product.show', $product->slug);

            $mainImageUrl = $product->image ? asset('uploads/' . $product->image) : asset('images/placeholder.jpg');
            $seenImages = [$mainImageUrl => true];
            $additionalImages = [];

            if (is_array($product->gallery)) {
                foreach ($product->gallery as $gImg) {
                    if (empty($gImg)) {
                        continue;
                    }
                    $url = asset('uploads/' . $gImg);
                    if (!isset($seenImages[$url])) {
                        $seenImages[$url] = true;
                        $additionalImages[] = $url;
                    }
                }
            }
            if ($product->relationLoaded('comboItems')) {
                foreach ($product->comboItems as $cItem) {
                    if (empty($cItem->image)) {
                        continue;
                    }
                    $url = asset('uploads/' . $cItem->image);
                    if (!isset($seenImages[$url])) {
                        $seenImages[$url] = true;
                        $additionalImages[] = $url;
                    }
                }
            }

            $addG($item, 'id', (string) $product->id);
            $addG($item, 'title', $title);
            $addG($item, 'description', $desc !== '' ? $desc : $title);
            $addG($item, 'link', $productUrl);
            $addG($item, 'image_link', $mainImageUrl);

            foreach (array_slice($additionalImages, 0, 10) as $extraImg) {
                $addG($item, 'additional_image_link', $extraImg);
            }

            $addG($item, 'availability', $product->isInStock() ? 'in_stock' : 'out_of_stock');
            $addG($item, 'price', number_format((float) $product->price, 2, '.', '') . ' BDT');

            if ($product->isOnSale()) {
                $addG($item, 'sale_price', number_format((float) $product->sale_price, 2, '.', '') . ' BDT');
                $saleValidFrom = ($product->updated_at && $product->updated_at->lte(now()))
                    ? $product->updated_at->copy()->startOfDay()->toIso8601String()
                    : now()->startOfDay()->toIso8601String();
                $addG($item, 'sale_price_effective_date', $saleValidFrom . '/' . $saleValidUntil);
            }

            $addG($item, 'brand', $siteName);
            $addG($item, 'condition', 'new');
            $addG($item, 'identifier_exists', 'no');
            $addG($item, 'mpn', $skuPrefix . '-' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT));
            // Google Product Taxonomy ID 479: Health & Beauty > Personal Care > Cosmetics > Perfume & Cologne
            $addG($item, 'google_product_category', '479');

            $productType = $product->category ? ('Perfumes > ' . $product->category->name) : 'Perfumes';
            $addG($item, 'product_type', $productType);

            $gender = strtolower(trim((string) ($product->gender ?? '')));
            $addG($item, 'gender', in_array($gender, ['male', 'female', 'unisex'], true) ? $gender : 'unisex');
            $addG($item, 'age_group', 'adult');

            $mlLabel = $product->ml_label;
            if (!empty($mlLabel) && strtolower($mlLabel) !== 'combo') {
                $addG($item, 'size', $mlLabel);
            }

            if (!empty($product->perfume_name)) {
                $groupKey = \Illuminate\Support\Str::slug($product->perfume_name . '-' . ($gender ?: 'unisex'));
                if ($groupKey !== '') {
                    $addG($item, 'item_group_id', mb_substr($groupKey, 0, 50, 'UTF-8'));
                }
            }

            $deliveryFee = $product->delivery_charge !== null ? (float) $product->delivery_charge : $globalDelivery;
            $shippingEl = $dom->createElementNS($gNs, 'g:shipping');
            $item->appendChild($shippingEl);
            $addG($shippingEl, 'country', 'BD');
            $addG($shippingEl, 'service', $deliveryFee <= 0 ? 'Free Home Delivery' : 'Standard Home Delivery');
            $addG($shippingEl, 'price', number_format(max(0, $deliveryFee), 2, '.', '') . ' BDT');
        }

        return response($dom->saveXML(), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=900',
        ]);
    }
}
