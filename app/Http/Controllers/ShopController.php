<?php

namespace App\Http\Controllers;

use App\Models\Offer;
use App\Models\Product;
use App\Models\Category;
use App\Services\ProductFilterMetadataService;
use App\Services\ProductSimilarityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;

class ShopController extends Controller
{
    public function index(Request $request)
    {
        $query = Product::active()
            ->inStock()
            ->with('category')
            ->withAvg(['reviews as approved_reviews_avg_rating' => fn($q) => $q->where('is_approved', true)], 'rating')
            ->withCount(['reviews as approved_reviews_count' => fn($q) => $q->where('is_approved', true)]);

        $activeCategoryModel = null;
        if ($request->filled('category')) {
            $categorySlug = trim((string) $request->category);
            $activeCategoryModel = Category::active()->where('slug', $categorySlug)->first();
            if (!$activeCategoryModel) {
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

        // Live Special Offers enabled for direct listing on /shop (supports both Fixed and Custom Blank-Slot offers)
        $shopOffers = collect();
        $shopOffersTotal = 0;
        if (Schema::hasTable('offers') && Schema::hasColumn('offers', 'show_in_shop')) {
            $offerFilters = [
                'category_id' => $activeCategoryModel?->id,
                'search' => $request->filled('search') ? trim((string) $request->search) : null,
                'gender' => $request->filled('gender') ? strtolower(trim((string) $request->gender)) : null,
                'size' => $request->filled('size') ? strtolower(trim((string) $request->size)) : null,
                'families' => $request->filled('family') ? array_values(array_filter(array_map('trim', (array) $request->family))) : [],
                'notes' => $request->filled('note') ? array_values(array_filter(array_map('trim', (array) $request->note))) : [],
                'occasions' => $request->filled('occasion') ? array_values(array_filter(array_map('trim', (array) $request->occasion))) : [],
                'min_price' => ($request->filled('min_price') && is_numeric($request->min_price)) ? (float) $request->min_price : null,
                'max_price' => ($request->filled('max_price') && is_numeric($request->max_price)) ? (float) $request->max_price : null,
            ];

            $matchingOffers = Offer::live()
                ->forShop()
                ->with(['products.category', 'shopCategory'])
                ->ordered()
                ->get()
                ->filter(fn (Offer $offer) => $offer->matchesShopFilters($offerFilters))
                ->values();

            $matchingOffers = match ($sort) {
                'price_low' => $matchingOffers->sortBy(fn (Offer $o) => (float) $o->offer_price)->values(),
                'price_high' => $matchingOffers->sortByDesc(fn (Offer $o) => (float) $o->offer_price)->values(),
                'discount' => $matchingOffers->sortByDesc(fn (Offer $o) => $o->discount_percent)->values(),
                'newest' => $matchingOffers->sortByDesc('created_at')->values(),
                'name' => $matchingOffers->sortBy(fn (Offer $o) => mb_strtolower((string) $o->title))->values(),
                default => $matchingOffers,
            };

            $shopOffersTotal = $matchingOffers->count();
            // Display shop-listed offers on Page 1 so pagination & mobile Load More never duplicate them
            if ((int) $request->get('page', 1) <= 1) {
                $shopOffers = $matchingOffers;
            }
        }

        // Build unified shop cards list interleaving offers & products in exact Product Organizer / chosen sort order
        $shopCards = collect();
        foreach ($shopOffers as $so) {
            $shopCards->push([
                'type' => 'offer',
                'model' => $so,
                'sort_order' => (int) ($so->sort_order ?? 0),
                'price' => (float) $so->offer_price,
                'discount' => (float) $so->discount_percent,
                'created_ts' => $so->created_at ? $so->created_at->timestamp : 0,
                'name' => mb_strtolower((string) $so->title),
                'id' => (int) $so->id,
            ]);
        }
        foreach ($products as $pr) {
            $shopCards->push([
                'type' => 'product',
                'model' => $pr,
                'sort_order' => (int) ($pr->sort_order ?? 0),
                'price' => (float) $pr->display_price,
                'discount' => (float) $pr->discount_percent,
                'created_ts' => $pr->created_at ? $pr->created_at->timestamp : 0,
                'name' => mb_strtolower((string) $pr->name),
                'id' => (int) $pr->id,
            ]);
        }

        if ($shopOffers->isNotEmpty()) {
            $shopCards = $shopCards->sort(function ($a, $b) use ($sort) {
                return match ($sort) {
                    'price_low' => $a['price'] <=> $b['price'],
                    'price_high' => $b['price'] <=> $a['price'],
                    'discount' => $b['discount'] <=> $a['discount'],
                    'newest' => $b['created_ts'] <=> $a['created_ts'],
                    'name' => strcmp($a['name'], $b['name']),
                    default => ($a['sort_order'] !== $b['sort_order'])
                        ? ($a['sort_order'] <=> $b['sort_order'])
                        : (($a['type'] !== $b['type']) ? ($a['type'] === 'offer' ? -1 : 1) : ($a['id'] <=> $b['id'])),
                };
            })->values();
        }

        $filterOptions = [
            'genders' => ProductFilterMetadataService::GENDERS,
            'families' => ProductFilterMetadataService::FRAGRANCE_FAMILIES,
            'notes' => ProductFilterMetadataService::POPULAR_NOTES,
            'occasions' => ProductFilterMetadataService::OCCASIONS,
            'sizes' => ProductFilterMetadataService::BOTTLE_SIZES,
        ];

        $personalizedProducts = ((int) $request->get('page', 1) <= 1 && !$request->filled('search'))
            ? app(\App\Services\BehavioralRecommendationService::class)->recommendForVisitor($request, [], 4, true)
            : collect();

        return view('shop', compact('products', 'categories', 'searchEventId', 'filterOptions', 'shopOffers', 'shopOffersTotal', 'shopCards', 'personalizedProducts'));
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

        $isInWishlist = \App\Models\Wishlist::where('product_id', $product->id)
            ->where(auth()->check() ? ['user_id' => auth()->id()] : ['session_id' => session()->getId()])
            ->exists();

        return view('product', compact('product', 'relatedProducts', 'eventId', 'screenshotReviews', 'sizeVariants', 'freeDeliveryThreshold', 'isInWishlist'));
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

        $offerResults = collect();
        if (Schema::hasTable('offers') && Schema::hasColumn('offers', 'show_in_shop')) {
            $liveCatId = !empty($categorySlug)
                ? Category::active()->where('slug', $categorySlug)->value('id')
                : null;
            $offerResults = Offer::live()
                ->forShop()
                ->with(['products.category', 'shopCategory'])
                ->ordered()
                ->get()
                ->filter(fn (Offer $o) => $o->matchesShopFilters([
                    'category_id' => $liveCatId,
                    'search' => $q,
                ]))
                ->take(3)
                ->map(function (Offer $offer) {
                    $orig = $offer->effective_original_price;
                    return [
                        'id' => 'offer_' . $offer->id,
                        'name' => $offer->title,
                        'slug' => $offer->slug,
                        'url' => route('offers.show', $offer->slug),
                        'price' => '৳' . number_format((float) $offer->offer_price, 2),
                        'original_price' => $orig ? '৳' . number_format($orig, 2) : null,
                        'discount_percent' => $offer->discount_percent > 0 ? $offer->discount_percent : null,
                        'image_url' => $offer->catalog_image_url,
                        'category_name' => '🔥 ' . ($offer->badge_text ?: __('messages.offers_special_offer_badge')),
                        'gender_label' => null,
                        'ml_label' => $offer->hasBlankSlots() ? ('🧩 ' . count($offer->normalized_blank_slots) . ' Custom') : 'Bundle',
                        'scent_notes' => $offer->description ? \Illuminate\Support\Str::limit(strip_tags((string) $offer->description), 60) : null,
                        'in_stock' => true,
                    ];
                })
                ->values();
        }

        return response()->json(['results' => $offerResults->concat($results)->take(10)->values()]);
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

        $liveOffers = Schema::hasTable('offers')
            ? Offer::live()->with(['products', 'shopCategory'])->ordered()->get()
            : collect();

        // Merge products & live offers in unified Product Organizer sort_order
        $feedEntries = collect();
        foreach ($products as $p) {
            $feedEntries->push(['kind' => 'product', 'sort_order' => (int) ($p->sort_order ?? 0), 'id' => (int) $p->id, 'model' => $p]);
        }
        foreach ($liveOffers as $of) {
            $feedEntries->push(['kind' => 'offer', 'sort_order' => (int) ($of->sort_order ?? 0), 'id' => (int) $of->id, 'model' => $of]);
        }
        $feedEntries = $feedEntries->sort(function ($a, $b) {
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }
            if ($a['kind'] !== $b['kind']) {
                return $a['kind'] === 'offer' ? -1 : 1;
            }
            return $a['id'] <=> $b['id'];
        })->values();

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

        foreach ($feedEntries as $entry) {
            $item = $channel->addChild('item');

            if ($entry['kind'] === 'offer') {
                /** @var Offer $offer */
                $offer = $entry['model'];
                $offerPrice = (float) $offer->offer_price;
                $origPrice = $offer->effective_original_price;
                $basePrice = ($origPrice !== null && $origPrice > $offerPrice) ? $origPrice : $offerPrice;

                $rawDesc = strip_tags((string) ($offer->description ?: $offer->title));
                if (trim($rawDesc) === '') {
                    $rawDesc = $offer->title;
                }
                // Prefer 1:1 Product Main Image for Facebook Catalog, falling back to banner/first product
                $imgUrl = $offer->catalog_image_url ?: asset('images/placeholder.jpg');

                // Matches Meta Pixel & CAPI content_ids ('offer_' . $offer->id)
                $item->addChild('g:id', 'offer_' . $offer->id, 'http://base.google.com/ns/1.0');
                $item->addChild('g:title', htmlspecialchars((string) $offer->title, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                $item->addChild('g:description', htmlspecialchars(mb_substr($rawDesc, 0, 5000, 'UTF-8'), ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                $item->addChild('g:link', htmlspecialchars(route('offers.show', $offer->slug), ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                $item->addChild('g:image_link', htmlspecialchars($imgUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                if (!empty($offer->image)) {
                    $bannerImgUrl = asset('uploads/' . $offer->image);
                    if ($bannerImgUrl !== $imgUrl) {
                        $item->addChild('g:additional_image_link', htmlspecialchars($bannerImgUrl, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                    }
                }
                $item->addChild('g:brand', htmlspecialchars($siteName, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                $item->addChild('g:condition', 'new', 'http://base.google.com/ns/1.0');
                $item->addChild('g:availability', 'in stock', 'http://base.google.com/ns/1.0');
                $item->addChild('g:price', number_format($basePrice, 2, '.', '') . ' BDT', 'http://base.google.com/ns/1.0');

                if ($origPrice !== null && $origPrice > $offerPrice) {
                    $item->addChild('g:sale_price', number_format($offerPrice, 2, '.', '') . ' BDT', 'http://base.google.com/ns/1.0');
                }

                $prodType = $offer->shopCategory ? $offer->shopCategory->name : 'Special Offers';
                $item->addChild('g:product_type', htmlspecialchars((string) $prodType, ENT_XML1 | ENT_QUOTES, 'UTF-8'), 'http://base.google.com/ns/1.0');
                continue;
            }

            /** @var Product $product */
            $product = $entry['model'];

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

        $liveOffers = Schema::hasTable('offers')
            ? Offer::live()->with(['products.category', 'shopCategory'])->ordered()->get()
            : collect();

        $gFeedEntries = collect();
        foreach ($products as $p) {
            $gFeedEntries->push(['kind' => 'product', 'sort_order' => (int) ($p->sort_order ?? 0), 'id' => (int) $p->id, 'model' => $p]);
        }
        foreach ($liveOffers as $of) {
            $gFeedEntries->push(['kind' => 'offer', 'sort_order' => (int) ($of->sort_order ?? 0), 'id' => (int) $of->id, 'model' => $of]);
        }
        $gFeedEntries = $gFeedEntries->sort(function ($a, $b) {
            if ($a['sort_order'] !== $b['sort_order']) {
                return $a['sort_order'] <=> $b['sort_order'];
            }
            if ($a['kind'] !== $b['kind']) {
                return $a['kind'] === 'offer' ? -1 : 1;
            }
            return $a['id'] <=> $b['id'];
        })->values();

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

        foreach ($gFeedEntries as $gEntry) {
            $item = $dom->createElement('item');
            $channel->appendChild($item);

            if ($gEntry['kind'] === 'offer') {
                /** @var Offer $offer */
                $offer = $gEntry['model'];
                $offerTitle = mb_substr(preg_replace('/\s+/u', ' ', trim((string) $offer->title)), 0, 150, 'UTF-8');
                $offerRawDesc = strip_tags((string) ($offer->description ?: $offer->title));
                $offerDesc = mb_substr(trim((string) preg_replace("/\r\n|\r/", "\n", $offerRawDesc)), 0, 5000, 'UTF-8');
                $offerUrl = route('offers.show', $offer->slug);

                // Prefer 1:1 Product Main Image for Google Shopping, include wide banner & product photos as additional images
                $offerMainImg = $offer->catalog_image_url ?: asset('images/placeholder.jpg');
                $seenOfferImgs = [$offerMainImg => true];
                $extraOfferImgs = [];
                if (!empty($offer->image)) {
                    $bannerUrl = asset('uploads/' . $offer->image);
                    if (!isset($seenOfferImgs[$bannerUrl])) {
                        $seenOfferImgs[$bannerUrl] = true;
                        $extraOfferImgs[] = $bannerUrl;
                    }
                }
                foreach ($offer->products as $op) {
                    if (empty($op->image)) {
                        continue;
                    }
                    $u = asset('uploads/' . $op->image);
                    if (!isset($seenOfferImgs[$u])) {
                        $seenOfferImgs[$u] = true;
                        $extraOfferImgs[] = $u;
                    }
                }

                $offerPrice = (float) $offer->offer_price;
                $offerOrig = $offer->effective_original_price;
                $offerBasePrice = ($offerOrig !== null && $offerOrig > $offerPrice) ? $offerOrig : $offerPrice;

                $addG($item, 'id', 'offer_' . $offer->id);
                $addG($item, 'title', $offerTitle);
                $addG($item, 'description', $offerDesc !== '' ? $offerDesc : $offerTitle);
                $addG($item, 'link', $offerUrl);
                $addG($item, 'image_link', $offerMainImg);

                foreach (array_slice($extraOfferImgs, 0, 10) as $extraImg) {
                    $addG($item, 'additional_image_link', $extraImg);
                }

                $addG($item, 'availability', 'in_stock');
                $addG($item, 'price', number_format($offerBasePrice, 2, '.', '') . ' BDT');

                if ($offerOrig !== null && $offerOrig > $offerPrice) {
                    $addG($item, 'sale_price', number_format($offerPrice, 2, '.', '') . ' BDT');
                    $validFrom = ($offer->starts_at && $offer->starts_at->lte(now()))
                        ? $offer->starts_at->copy()->toIso8601String()
                        : (($offer->updated_at && $offer->updated_at->lte(now()))
                            ? $offer->updated_at->copy()->startOfDay()->toIso8601String()
                            : now()->startOfDay()->toIso8601String());
                    $validUntil = ($offer->expires_at && $offer->expires_at->isFuture())
                        ? $offer->expires_at->copy()->toIso8601String()
                        : $saleValidUntil;
                    $addG($item, 'sale_price_effective_date', $validFrom . '/' . $validUntil);
                }

                $addG($item, 'brand', $siteName);
                $addG($item, 'condition', 'new');
                $addG($item, 'identifier_exists', 'no');
                $addG($item, 'mpn', $skuPrefix . '-OFFER-' . str_pad((string) $offer->id, 4, '0', STR_PAD_LEFT));
                $addG($item, 'google_product_category', '479');
                $addG($item, 'product_type', 'Perfumes > ' . ($offer->shopCategory ? $offer->shopCategory->name : 'Special Offers'));

                $titleLow = mb_strtolower((string) $offer->title);
                $offerGender = 'unisex';
                if (preg_match('/\b(men|male|men\'s)\b/i', $titleLow) && !preg_match('/\b(women|female)\b/i', $titleLow)) {
                    $offerGender = 'male';
                } elseif (preg_match('/\b(women|female|women\'s)\b/i', $titleLow) && !preg_match('/\b(men|male)\b/i', $titleLow)) {
                    $offerGender = 'female';
                }
                $addG($item, 'gender', $offerGender);
                $addG($item, 'age_group', 'adult');

                $offerHighlights = [];
                if ($offer->hasBlankSlots()) {
                    $offerHighlights[] = 'Customizable special offer — pick ' . count($offer->normalized_blank_slots) . ' favorite fragrance(s)';
                }
                if ($offer->products->isNotEmpty()) {
                    $offerHighlights[] = mb_substr('Includes: ' . $offer->products->pluck('name')->implode(', '), 0, 150, 'UTF-8');
                }
                $offerHighlights[] = 'Long-lasting inspired Eau de Parfum crafted for humid weather';

                $offerDeliveryFee = $offer->delivery_charge !== null ? (float) $offer->delivery_charge : $globalDelivery;
                $offerHighlights[] = $offerDeliveryFee <= 0
                    ? 'Free Home Delivery across Bangladesh with Cash on Delivery'
                    : 'Fast nationwide home delivery in Bangladesh with Cash on Delivery';

                foreach (array_slice($offerHighlights, 0, 5) as $ohl) {
                    $addG($item, 'product_highlight', $ohl);
                }

                $shippingEl = $dom->createElementNS($gNs, 'g:shipping');
                $item->appendChild($shippingEl);
                $addG($shippingEl, 'country', 'BD');
                $addG($shippingEl, 'service', $offerDeliveryFee <= 0 ? 'Free Home Delivery' : 'Standard Home Delivery');
                $addG($shippingEl, 'price', number_format(max(0, $offerDeliveryFee), 2, '.', '') . ' BDT');
                continue;
            }

            /** @var Product $product */
            $product = $gEntry['model'];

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
            $mlNumber = null;
            if (!empty($mlLabel) && strtolower($mlLabel) !== 'combo') {
                $addG($item, 'size', $mlLabel);
                if (preg_match('/^(\d+)\s*ml$/i', trim($mlLabel), $mlMatch)) {
                    $mlNumber = (int) $mlMatch[1];
                }
            } elseif (preg_match('/(\d+)\s*pcs.*?(\d+)\s*ml/i', (string) $product->name, $comboMlMatch)) {
                $mlNumber = (int) $comboMlMatch[1] * (int) $comboMlMatch[2];
            }

            if ($mlNumber !== null && $mlNumber > 0) {
                $addG($item, 'unit_pricing_measure', $mlNumber . ' ml');
                $addG($item, 'unit_pricing_base_measure', '100 ml');
            }

            // Product highlights (concise Google Shopping bullet points)
            $highlights = [];
            if (!empty($product->scent_notes)) {
                $highlights[] = mb_substr('Scent Notes: ' . trim((string) $product->scent_notes), 0, 150, 'UTF-8');
            }
            if (!empty($product->fragrance_family)) {
                $highlights[] = mb_substr('Fragrance Family: ' . trim((string) $product->fragrance_family), 0, 150, 'UTF-8');
            }
            if ($mlNumber !== null && $mlNumber > 0) {
                $highlights[] = (!empty($mlLabel) && strtolower($mlLabel) !== 'combo')
                    ? "Portable {$mlLabel} fine-mist glass spray bottle"
                    : "Multi-bottle discovery set ({$mlNumber}ml total volume)";
            }
            $highlights[] = 'Long-lasting inspired Eau de Parfum crafted for humid weather';

            $deliveryFee = $product->delivery_charge !== null ? (float) $product->delivery_charge : $globalDelivery;
            $highlights[] = $deliveryFee <= 0
                ? 'Free Home Delivery across Bangladesh with Cash on Delivery'
                : 'Fast nationwide home delivery in Bangladesh with Cash on Delivery';

            foreach (array_slice($highlights, 0, 5) as $hl) {
                $addG($item, 'product_highlight', $hl);
            }

            // Structured product_detail attributes for Google Shopping query matching
            $details = array_filter([
                'Fragrance Family' => !empty($product->fragrance_family) ? trim((string) $product->fragrance_family) : null,
                'Scent Notes' => !empty($product->scent_notes) ? mb_substr(trim((string) $product->scent_notes), 0, 150, 'UTF-8') : null,
                'Occasion' => !empty($product->occasion) ? trim((string) $product->occasion) : null,
                'Bottle Volume' => $mlNumber ? ($mlNumber . ' ml') : null,
            ]);
            foreach ($details as $attrName => $attrVal) {
                $detailEl = $dom->createElementNS($gNs, 'g:product_detail');
                $item->appendChild($detailEl);
                $addG($detailEl, 'section_name', 'Fragrance');
                $addG($detailEl, 'attribute_name', $attrName);
                $addG($detailEl, 'attribute_value', $attrVal);
            }

            if (!empty($product->perfume_name)) {
                $groupKey = \Illuminate\Support\Str::slug($product->perfume_name . '-' . ($gender ?: 'unisex'));
                if ($groupKey !== '') {
                    $addG($item, 'item_group_id', mb_substr($groupKey, 0, 50, 'UTF-8'));
                }
            }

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

    /**
     * Google Merchant Center Product Reviews XML Feed v2.3 (/google-product-reviews.xml).
     * Exports only approved, genuine customer reviews linked to active products.
     */
    public function googleProductReviewsFeed()
    {
        $settings = \Illuminate\Support\Facades\Cache::remember('site_settings', 60 * 24, function () {
            return \App\Models\Setting::pluck('value', 'key')->toArray();
        });

        $siteName = !empty($settings['site_name']) ? trim((string) $settings['site_name']) : 'Nawarika';
        $skuPrefix = !empty($settings['product_id_prefix']) ? trim((string) $settings['product_id_prefix']) : 'NAWARIKA';

        $reviews = \App\Models\ProductReview::query()
            ->where('is_approved', true)
            ->whereHas('product', fn($q) => $q->active())
            ->with('product')
            ->latest('id')
            ->take(5000)
            ->get();

        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $feed = $dom->createElement('feed');
        $feed->setAttribute('xmlns:vc', 'http://www.w3.org/2007/XMLSchema-versioning');
        $feed->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $feed->setAttribute('xsi:noNamespaceSchemaLocation', 'http://www.google.com/shopping/reviews/schema/product/2.3/product_reviews.xsd');
        $dom->appendChild($feed);

        $clean = static function (?string $text): string {
            return trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $text));
        };

        $addEl = static function (\DOMElement $parent, string $name, ?string $value = null) use ($dom, $clean): \DOMElement {
            $el = $dom->createElement($name);
            if ($value !== null) {
                $el->appendChild($dom->createTextNode($clean($value)));
            }
            $parent->appendChild($el);
            return $el;
        };

        $addEl($feed, 'version', '2.3');
        $publisher = $addEl($feed, 'publisher');
        $addEl($publisher, 'name', $siteName);
        if (!empty($settings['web_icon'])) {
            $addEl($publisher, 'favicon', asset('uploads/' . $settings['web_icon']));
        }

        $reviewsNode = $addEl($feed, 'reviews');

        foreach ($reviews as $review) {
            $product = $review->product;
            if (!$product || trim((string) $review->review_text) === '') {
                continue;
            }

            $productUrl = route('product.show', $product->slug);
            $mpn = $skuPrefix . '-' . str_pad((string) $product->id, 5, '0', STR_PAD_LEFT);

            $revNode = $addEl($reviewsNode, 'review');
            $addEl($revNode, 'review_id', 'rev_' . $review->id);

            $reviewerNode = $addEl($revNode, 'reviewer');
            $reviewerName = $addEl($reviewerNode, 'name', trim((string) $review->customer_name) ?: 'Verified Customer');
            $reviewerName->setAttribute('is_anonymous', 'false');

            $addEl($revNode, 'review_timestamp', ($review->created_at ?? now())->toIso8601String());
            $addEl($revNode, 'content', mb_substr(strip_tags((string) $review->review_text), 0, 4000, 'UTF-8'));

            $reviewUrlEl = $addEl($revNode, 'review_url', $productUrl . '#tab-reviews');
            $reviewUrlEl->setAttribute('type', 'singleton');

            $ratingsNode = $addEl($revNode, 'ratings');
            $overall = $addEl($ratingsNode, 'overall', (string) max(1, min(5, (int) $review->rating)));
            $overall->setAttribute('min', '1');
            $overall->setAttribute('max', '5');

            $productsNode = $addEl($revNode, 'products');
            $prodNode = $addEl($productsNode, 'product');
            $idsNode = $addEl($prodNode, 'product_ids');

            $skusNode = $addEl($idsNode, 'skus');
            $addEl($skusNode, 'sku', (string) $product->id);

            $mpnsNode = $addEl($idsNode, 'mpns');
            $addEl($mpnsNode, 'mpn', $mpn);

            $brandsNode = $addEl($idsNode, 'brands');
            $addEl($brandsNode, 'brand', $siteName);

            $addEl($prodNode, 'product_name', $product->name);
            $addEl($prodNode, 'product_url', $productUrl);

            $addEl($revNode, 'is_spam', 'false');
        }

        return response($dom->saveXML(), 200, [
            'Content-Type' => 'application/xml; charset=utf-8',
            'Cache-Control' => 'public, max-age=1800',
        ]);
    }

    /**
     * Allow genuine customers to submit a review on a product page (queued for admin approval).
     */
    public function submitReview(Request $request, string $slug)
    {
        $product = Product::where('slug', $slug)->active()->firstOrFail();

        // Silent honeypot drop for bots
        if (trim((string) $request->input('website', '')) !== '') {
            return redirect(route('product.show', $product->slug) . '#tab-reviews')
                ->with('success', __('messages.review_submitted_pending'));
        }

        $validated = $request->validate([
            'customer_name' => 'required|string|min:2|max:80',
            'rating' => 'required|integer|min:1|max:5',
            'review_text' => 'required|string|min:8|max:1000',
        ]);

        \App\Models\ProductReview::create([
            'product_id' => $product->id,
            'customer_name' => trim(strip_tags($validated['customer_name'])),
            'rating' => (int) $validated['rating'],
            'review_text' => trim(strip_tags($validated['review_text'])),
            'is_approved' => false,
        ]);

        return redirect(route('product.show', $product->slug) . '#tab-reviews')
            ->with('success', __('messages.review_submitted_pending'));
    }
}
