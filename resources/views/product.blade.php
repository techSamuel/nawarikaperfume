@extends('layouts.app')
@section('title', $product->translated_name)
@section('canonical', route('product.show', $product->slug))
@if($product->seo_description)
@section('meta_description', $product->seo_description)
@endif
@section('og_type', 'product')
@if($product->image)
@section('meta_image', asset('uploads/' . $product->image))
@endif

@push('meta')
    <meta property="product:retailer_item_id" content="{{ $product->id }}">
    <meta property="product:price:amount"
        content="{{ number_format((float) ($product->sale_price ?? $product->price), 2, '.', '') }}">
    <meta property="product:price:currency" content="BDT">
    <meta property="product:availability" content="{{ $product->isInStock() ? 'in stock' : 'out of stock' }}">
    <meta property="product:condition" content="new">
    <meta property="product:brand" content="{{ $settings['site_name'] ?? 'LUXE' }}">
@endpush

@php
    $includedPerfumes = $product->relationLoaded('comboItems')
        ? $product->comboItems
        : $product->comboItems()->with('category')->get();

    // Prepare unified media array (Main image, gallery images, linked single perfume photos, videos)
    $mediaList = [];
    $seenImageUrls = [];
    if (is_array($product->videos)) {
        foreach ($product->videos as $vid) {
            $mediaList[] = ['type' => 'video', 'url' => asset('uploads/' . $vid)];
        }
    }
    if ($product->image) {
        $mainUrl = asset('uploads/' . $product->image);
        $mediaList[] = ['type' => 'image', 'url' => $mainUrl];
        $seenImageUrls[$mainUrl] = true;
    }
    if (is_array($product->gallery)) {
        foreach ($product->gallery as $gImg) {
            $gUrl = asset('uploads/' . $gImg);
            if (!isset($seenImageUrls[$gUrl])) {
                $mediaList[] = ['type' => 'image', 'url' => $gUrl];
                $seenImageUrls[$gUrl] = true;
            }
        }
    }
    foreach ($includedPerfumes as $cItem) {
        if (!empty($cItem->image)) {
            $cUrl = asset('uploads/' . $cItem->image);
            if (!isset($seenImageUrls[$cUrl])) {
                $mediaList[] = ['type' => 'image', 'url' => $cUrl];
                $seenImageUrls[$cUrl] = true;
            }
        }
    }
    $hasMedia = count($mediaList) > 0;

    // Structured Data for Google Rich Snippets & Meta Microdata
    $schemaImages = array_keys($seenImageUrls);
    $brandName = !empty($settings['site_name']) ? $settings['site_name'] : 'Nawarika';
    $deliveryFee = (float) ($product->delivery_charge ?? ($settings['global_delivery_charge'] ?? 50));
    $unitDisplayPrice = number_format((float) $product->display_price, 2, '.', '');
    $offerValidFrom = ($product->updated_at && $product->updated_at->lte(now()))
        ? $product->updated_at->copy()->startOfDay()->toIso8601String()
        : now()->startOfDay()->toIso8601String();

    $productMlSize = $product->ml_label;
    $productGroupId = !empty($product->perfume_name)
        ? \Illuminate\Support\Str::slug($product->perfume_name . '-' . ($product->gender ?: 'unisex'))
        : null;

    $productSchema = array_filter([
        '@type' => 'Product',
        'name' => $product->name,
        'url' => route('product.show', $product->slug),
        'image' => $schemaImages,
        'description' => $product->seoDescription(300),
        'sku' => (string) $product->id,
        'productID' => (string) $product->id,
        'inProductGroupWithID' => $productGroupId ?: null,
        'size' => (!empty($productMlSize) && strtolower($productMlSize) !== 'combo') ? $productMlSize : null,
        'category' => $product->category?->name,
        'brand' => [
            '@type' => 'Brand',
            'name' => $brandName,
        ],
        'offers' => [
            '@type' => 'Offer',
            'url' => route('product.show', $product->slug),
            'priceCurrency' => 'BDT',
            'price' => $unitDisplayPrice,
            'validFrom' => $offerValidFrom,
            'priceValidUntil' => now()->addYear()->format('Y-m-d'),
            'itemCondition' => 'https://schema.org/NewCondition',
            'availability' => $product->isInStock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
            'shippingDetails' => [
                '@type' => 'OfferShippingDetails',
                'shippingRate' => [
                    '@type' => 'MonetaryAmount',
                    'value' => number_format($deliveryFee, 2, '.', ''),
                    'currency' => 'BDT',
                ],
                'shippingDestination' => [
                    '@type' => 'DefinedRegion',
                    'addressCountry' => 'BD',
                ],
                'deliveryTime' => [
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => [
                        '@type' => 'QuantitativeValue',
                        'minValue' => 0,
                        'maxValue' => 1,
                        'unitCode' => 'DAY',
                    ],
                    'transitTime' => [
                        '@type' => 'QuantitativeValue',
                        'minValue' => 1,
                        'maxValue' => 5,
                        'unitCode' => 'DAY',
                    ],
                ],
            ],
            'hasMerchantReturnPolicy' => [
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => 'BD',
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                'merchantReturnDays' => 2,
                'returnMethod' => 'https://schema.org/ReturnByMail',
                'returnFees' => 'https://schema.org/FreeReturn',
            ],
        ],
    ]);

    if ($product->reviews && $product->reviews->count() > 0) {
        $productSchema['aggregateRating'] = [
            '@type' => 'AggregateRating',
            'ratingValue' => number_format((float) $product->reviews->avg('rating'), 1, '.', ''),
            'reviewCount' => (int) $product->reviews->count(),
            'bestRating' => '5',
            'worstRating' => '1',
        ];
        $productSchema['review'] = $product->reviews->take(5)->map(fn($rev) => [
            '@type' => 'Review',
            'author' => ['@type' => 'Person', 'name' => $rev->customer_name],
            'datePublished' => $rev->created_at?->format('Y-m-d'),
            'reviewBody' => (string) $rev->review_text,
            'reviewRating' => [
                '@type' => 'Rating',
                'ratingValue' => (int) $rev->rating,
                'bestRating' => 5,
                'worstRating' => 1,
            ],
        ])->values()->all();
    }

    $breadcrumbItems = [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => route('shop')],
    ];
    if ($product->category) {
        $breadcrumbItems[] = [
            '@type' => 'ListItem',
            'position' => 3,
            'name' => $product->category->name,
            'item' => route('shop', ['category' => $product->category->slug]),
        ];
    }
    $breadcrumbItems[] = [
        '@type' => 'ListItem',
        'position' => count($breadcrumbItems) + 1,
        'name' => $product->name,
        'item' => route('product.show', $product->slug),
    ];

    $schemaData = [
        '@context' => 'https://schema.org',
        '@graph' => [
            $productSchema,
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => $breadcrumbItems,
            ],
        ],
    ];
@endphp

@push('scripts')
    <script type="application/ld+json">
    {!! json_encode($schemaData, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}
    </script>
@endpush

@section('content')
    <div class="cyber-product-wrapper">
        <div class="container">

            {{-- CYBER BREADCRUMB --}}
            <nav class="cyber-breadcrumb" aria-label="breadcrumb">
                <a href="{{ route('home') }}">{{ __('messages.home') }}</a>
                <span class="separator">/</span>
                <a href="{{ route('shop') }}">{{ __('messages.shop') }}</a>
                @if($product->category)
                    <span class="separator">/</span>
                    <a href="{{ route('shop', ['category' => $product->category->slug]) }}">{{ $product->category->translated_name }}</a>
                @endif
                <span class="separator">/</span>
                <span class="current">{{ $product->name }}</span>
            </nav>

            {{-- MAIN PRODUCT MATRIX --}}
            <div class="product-cyber-grid">

                {{-- 1. FUTURISTIC MEDIA GALLERY STAGE --}}
                <div class="cyber-gallery">
                    <div class="cyber-media-stage-wrapper">

                        {{-- Media Type Badge Overlay --}}
                        <div class="media-type-badge" id="mediaBadge">
                            <span class="dot"></span>
                            <span id="badgeText">MEDIA 01 / {{ max(1, count($mediaList)) }}</span>
                        </div>

                        {{-- Lightbox Zoom Button --}}
                        <button type="button" class="cyber-zoom-btn" onclick="openLightbox()" aria-label="Expand view">
                            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                stroke-width="2">
                                <path d="M15 3h6v6M14 10l7-7M9 21H3v-6M10 14l-7 7"></path>
                            </svg>
                        </button>

                        {{-- Main Viewport Container --}}
                        <div class="cyber-main-viewport" id="mainViewport" onclick="openLightbox()">
                            @if($hasMedia)
                                @if($mediaList[0]['type'] === 'image')
                                    <img src="{{ $mediaList[0]['url'] }}" alt="{{ $product->name }}" id="mainMediaElement" width="700" height="700" fetchpriority="high" decoding="async">
                                @else
                                    <video src="{{ $mediaList[0]['url'] }}" controls autoplay loop muted
                                        id="mainMediaElement"></video>
                                @endif
                            @else
                                <div style="font-size: 5rem; opacity: 0.5;">🛍️</div>
                            @endif
                        </div>
                    </div>

                    {{-- Thumbnail Matrix Bar --}}
                    @if(count($mediaList) > 1)
                        <div class="cyber-thumb-matrix" id="thumbMatrix">
                            @foreach($mediaList as $index => $media)
                                <div class="cyber-thumb-item {{ $index === 0 ? 'active' : '' }}" onclick="switchMedia({{ $index }})"
                                    data-type="{{ $media['type'] }}" data-url="{{ $media['url'] }}">
                                    @if($media['type'] === 'image')
                                        <img src="{{ $media['url'] }}" alt="Thumbnail {{ $index + 1 }}" width="80" height="80" loading="lazy" decoding="async">
                                    @else
                                        <video src="{{ $media['url'] }}" muted preload="none"></video>
                                        <div class="video-thumb-play">▶</div>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- 2. PRODUCT PURCHASE & INFO CONSOLE (HUD) --}}
                <div class="cyber-info-console">
                    @if($product->category)
                        <div class="cyber-category-tag">
                            <span>●</span> {{ $product->category->translated_name }}
                        </div>
                    @endif

                    <h1 class="cyber-product-title">{{ $product->translated_name }}</h1>

                    {{-- ABOVE-THE-FOLD SOCIAL PROOF & COD REASSURANCE BAR --}}
                    @php
                        $reviewCount = $product->reviews ? $product->reviews->count() : 0;
                        $avgRating = $reviewCount > 0 ? round((float) $product->reviews->avg('rating'), 1) : null;
                        $proofShotCount = isset($screenshotReviews) ? $screenshotReviews->count() : 0;
                    @endphp
                    <div class="product-social-proof-strip" style="display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin: 8px 0 12px;">
                        @if($reviewCount > 0)
                            <button type="button" onclick="jumpToProductTab('reviews')" class="pill-badge pill-rating" style="font-size:0.77rem;">
                                ★ {{ number_format($avgRating, 1) }} <span style="opacity:0.85;">({{ $reviewCount }} {{ $reviewCount === 1 ? __('messages.review_singular') : __('messages.review_plural') }})</span>
                            </button>
                        @endif
                        @if($proofShotCount > 0)
                            <button type="button" onclick="jumpToProductTab('screenshots')" class="pill-badge pill-proof" style="font-size:0.77rem;">
                                📸 {{ $proofShotCount }}+ {{ __('messages.customer_proofs') }}
                            </button>
                        @endif
                        <span class="pill-badge pill-cod" style="font-size:0.77rem;">
                            💵 {{ __('messages.cod_pay_zero_now') }}
                        </span>
                    </div>

                    @if($product->gender_label || $product->ml_label || $product->scent_notes)
                        <div style="display: flex; flex-wrap: wrap; gap: 6px; margin: 6px 0 14px; align-items: center;">
                            @if($product->gender_label)
                                <a href="{{ route('shop', ['gender' => $product->gender]) }}" class="pill-badge {{ $product->gender === 'male' ? 'pill-male' : ($product->gender === 'female' ? 'pill-female' : 'pill-unisex') }}">
                                    {{ $product->gender === 'male' ? '♂' : ($product->gender === 'female' ? '♀' : '⚧') }} {{ __('messages.' . strtolower($product->gender)) }}
                                </a>
                            @endif
                            @if($product->ml_label)
                                <a href="{{ route('shop', ['size' => strtolower((string) ($product->bottle_size ?: $product->ml_label))]) }}" class="pill-badge pill-size">
                                    🧴 {{ $product->ml_label }}
                                </a>
                            @endif
                            @foreach(array_slice($product->scent_notes_list, 0, 4) as $noteChip)
                                <a href="{{ route('shop', ['note' => $noteChip]) }}" class="pill-badge pill-note" style="font-size: 0.72rem; padding: 3px 9px;">
                                    🌿 {{ $noteChip }}
                                </a>
                            @endforeach
                        </div>
                    @endif

                    {{-- PRICE DISPLAY PANEL --}}
                    <div class="cyber-price-panel">
                        <span class="cyber-price-current"
                            id="unitPriceDisplay">৳{{ number_format($product->display_price, 2) }}</span>
                        @if($product->isOnSale())
                            <span class="cyber-price-original">৳{{ number_format($product->price, 2) }}</span>
                            <span class="cyber-discount-pill">{{ $product->discount_percent }}% {{ __('messages.off') }}</span>
                        @endif
                    </div>

                    {{-- ONE-TAP BOTTLE SIZE SWITCHER (5ml / 6ml / 15ml / 30ml) --}}
                    @if(isset($sizeVariants) && $sizeVariants->count() > 1)
                        <div class="product-size-switcher" style="margin: 14px 0 18px;">
                            <div style="font-size: 0.78rem; font-weight: 700; color: var(--text-secondary); text-transform: uppercase; letter-spacing: 0.6px; margin-bottom: 8px;">
                                🧴 {{ __('messages.choose_bottle_size') }}
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(84px, 1fr)); gap: 8px;">
                                @foreach($sizeVariants as $variant)
                                    @php $isCurrentSize = $variant->id === $product->id; @endphp
                                    <a href="{{ route('product.show', $variant->slug) }}"
                                       class="size-variant-pill {{ $isCurrentSize ? 'active' : '' }}"
                                       style="display:flex; flex-direction:column; align-items:center; justify-content:center; padding:9px 8px; border-radius:10px; text-decoration:none; border:1px solid {{ $isCurrentSize ? 'var(--accent-primary)' : 'var(--border-color)' }}; background:{{ $isCurrentSize ? 'rgba(99, 102, 241, 0.16)' : 'var(--bg-card)' }}; color:var(--text-primary); position:relative; transition:all 0.18s ease;">
                                        @if($loop->last && $sizeVariants->count() >= 3)
                                            <span style="position:absolute; top:-8px; right:6px; font-size:0.6rem; font-weight:800; padding:1px 5px; border-radius:999px; background:#10b981; color:#041f14; letter-spacing:0.3px;">{{ __('messages.best_value') }}</span>
                                        @endif
                                        <span style="font-size:0.88rem; font-weight:800; color:{{ $isCurrentSize ? 'var(--accent-primary)' : 'var(--text-primary)' }};">
                                            {{ $variant->parsed_ml ?? '' }}ml
                                        </span>
                                        <span style="font-size:0.74rem; font-weight:600; color:var(--text-muted); margin-top:2px;">
                                            ৳{{ number_format($variant->display_price, 0) }}
                                        </span>
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    {{-- VISUAL SCENT PROFILE & SPRAY METER (CRO) --}}
                    @php
                        $parsedMl = 0;
                        if (!empty($product->ml_label) && preg_match('/^(\d+)\s*ml$/i', trim($product->ml_label), $pm)) {
                            $parsedMl = (int) $pm[1];
                        } elseif (!empty($product->parsed_ml)) {
                            $parsedMl = (int) $product->parsed_ml;
                        } elseif (preg_match('/(\d+)\s*pcs.*?(\d+)\s*ml/i', (string) $product->name, $cm)) {
                            $parsedMl = (int) $cm[1] * (int) $cm[2];
                        } elseif (preg_match('/\b(\d+)\s*ml\b/i', (string) $product->name, $nm)) {
                            $parsedMl = (int) $nm[1];
                        }
                        $sprayEstimate = match (true) {
                            $parsedMl === 5 => '~50–70',
                            $parsedMl === 6 => '~60–80',
                            $parsedMl === 15 => '~150–200',
                            $parsedMl === 30 => '~300–400',
                            $parsedMl >= 45 => '~' . ($parsedMl * 10) . '+',
                            default => '~150+',
                        };
                        $bdNow = now('Asia/Dhaka');
                        $etaStart = $bdNow->copy()->addDays(1)->format('M d');
                        $etaEnd = $bdNow->copy()->addDays(3)->format('M d');
                        $isInWishlist = $isInWishlist ?? false;
                    @endphp
                    <div class="scent-profile-meter" style="display:grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap:8px; margin-bottom:14px;">
                        <div style="padding:9px 11px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                            <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.4px;">⏱️ {{ __('messages.scent_longevity') }}</div>
                            <div style="font-size:0.84rem; font-weight:800; color:var(--text-primary); margin-top:2px;">{{ __('messages.scent_longevity_val') }}</div>
                            <div style="height:4px; border-radius:999px; background:rgba(16,185,129,0.16); margin-top:5px; overflow:hidden;"><div style="width:86%; height:100%; background:#10b981; border-radius:999px;"></div></div>
                        </div>
                        <div style="padding:9px 11px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                            <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.4px;">💨 {{ __('messages.scent_sprays') }}</div>
                            <div style="font-size:0.84rem; font-weight:800; color:var(--text-primary); margin-top:2px;">
                                {{ $sprayEstimate }}
                                @if($parsedMl > 0)
                                    <span style="font-size:0.72rem; font-weight:600; color:var(--accent-primary);">({{ $parsedMl }}ml)</span>
                                @endif
                            </div>
                            <div style="height:4px; border-radius:999px; background:rgba(99,102,241,0.16); margin-top:5px; overflow:hidden;"><div style="width:{{ min(100, max(30, $parsedMl * 3)) }}%; height:100%; background:#6366f1; border-radius:999px;"></div></div>
                        </div>
                        @if(!empty($product->fragrance_family))
                            <div style="padding:8px 11px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.4px;">🌿 {{ __('messages.scent_family_short') }}</div>
                                <div style="font-size:0.8rem; font-weight:700; color:var(--text-primary); margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="{{ $product->fragrance_family }}">{{ $product->fragrance_family }}</div>
                            </div>
                        @endif
                        @if(!empty($product->occasion))
                            <div style="padding:8px 11px; border-radius:10px; background:var(--bg-secondary); border:1px solid var(--border-color);">
                                <div style="font-size:0.68rem; color:var(--text-muted); text-transform:uppercase; letter-spacing:0.4px;">🎯 {{ __('messages.scent_occasion_short') }}</div>
                                <div style="font-size:0.8rem; font-weight:700; color:var(--text-primary); margin-top:2px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;" title="{{ $product->occasion }}">{{ $product->occasion }}</div>
                            </div>
                        @endif
                    </div>

                    {{-- DYNAMIC STOCK METER --}}
                    <div class="cyber-stock-meter {{ $product->isInStock() ? '' : 'out-of-stock' }}">
                        <div class="stock-meter-header">
                            <div class="stock-meter-status">
                                <span class="stock-dot"></span>
                                @if($product->isInStock())
                                    <span>{{ __('messages.in_stock_ready') }}</span>
                                @else
                                    <span>{{ __('messages.currently_out_of_stock') }}</span>
                                @endif
                            </div>
                            <span style="font-weight: 700;">
                                {{ $product->isInStock() ? $product->stock . ' ' . __('messages.units_left') : __('messages.zero_available') }}
                            </span>
                        </div>
                        <div class="stock-meter-bar-track">
                            @php
                                $stockPercentage = $product->isInStock() ? min(100, max(15, ($product->stock / 50) * 100)) : 0;
                            @endphp
                            <div class="stock-meter-bar-fill" style="width: {{ $stockPercentage }}%;"></div>
                        </div>
                    </div>

                    {{-- PURCHASE CONTROLS --}}
                    @php
                        $bottleTypeOption = $product->resolvedBottleTypeOption();
                        $defaultBottleType = $product->resolvedDefaultBottleType();
                        $showSprayOption = in_array($bottleTypeOption, ['both', 'spray'], true);
                        $showRollOnOption = in_array($bottleTypeOption, ['both', 'roll_on'], true);
                        $isSingleBottleOption = $bottleTypeOption !== 'both';
                    @endphp
                    @if($product->isInStock())
                        <form action="{{ route('cart.add', $product->id) }}" method="POST" id="productAddToCartForm" class="cyber-actions-group">
                            @csrf

                            <div class="bottle-type-selector" id="productBottleTypeSelector" data-bottle-mode="{{ $bottleTypeOption }}">
                                <div class="bottle-type-header">
                                    <span class="bottle-type-label">🧴 {{ __('messages.bottle_type_label') }}</span>
                                </div>
                                <div class="bottle-type-grid {{ $isSingleBottleOption ? 'is-single-option' : '' }}" role="radiogroup" aria-label="{{ __('messages.bottle_type_label') }}">
                                    @if($showSprayOption)
                                        @php $sprayChecked = $bottleTypeOption === 'spray' || $defaultBottleType === 'spray'; @endphp
                                        <label class="bottle-type-option {{ $sprayChecked ? 'is-selected' : '' }}" data-bottle-option="spray">
                                            <input type="radio" name="bottle_type" value="spray" {{ $sprayChecked ? 'checked' : '' }} onchange="syncProductBottleType(this)">
                                            <span class="bottle-type-icon" aria-hidden="true">💨</span>
                                            <span class="bottle-type-text">
                                                <span class="bottle-type-title">
                                                    {{ __('messages.bottle_type_spray') }}
                                                    @if($bottleTypeOption === 'both' && $defaultBottleType === 'spray')
                                                        <span class="bottle-type-default-pill">{{ __('messages.bottle_type_default_tag') }}</span>
                                                    @endif
                                                </span>
                                                <span class="bottle-type-sub">{{ __('messages.bottle_type_spray_sub') }}</span>
                                            </span>
                                            <span class="bottle-type-check" aria-hidden="true">✓</span>
                                        </label>
                                    @endif
                                    @if($showRollOnOption)
                                        @php $rollOnChecked = $bottleTypeOption === 'roll_on' || ($bottleTypeOption === 'both' && $defaultBottleType === 'roll_on'); @endphp
                                        <label class="bottle-type-option {{ $rollOnChecked ? 'is-selected' : '' }}" data-bottle-option="roll_on">
                                            <input type="radio" name="bottle_type" value="roll_on" {{ $rollOnChecked ? 'checked' : '' }} onchange="syncProductBottleType(this)">
                                            <span class="bottle-type-icon" aria-hidden="true">🫧</span>
                                            <span class="bottle-type-text">
                                                <span class="bottle-type-title">
                                                    {{ __('messages.bottle_type_roll_on') }}
                                                    @if($bottleTypeOption === 'both' && $defaultBottleType === 'roll_on')
                                                        <span class="bottle-type-default-pill">{{ __('messages.bottle_type_default_tag') }}</span>
                                                    @endif
                                                </span>
                                                <span class="bottle-type-sub">{{ __('messages.bottle_type_roll_on_sub') }}</span>
                                            </span>
                                            <span class="bottle-type-check" aria-hidden="true">✓</span>
                                        </label>
                                    @endif
                                </div>
                            </div>

                            <div class="cyber-qty-row">
                                <span class="cyber-qty-label">{{ __('messages.quantity') }}</span>
                                <div class="cyber-qty-box">
                                    <button type="button" class="cyber-qty-btn" onclick="updateQty(-1)">−</button>
                                    <input type="number" name="quantity" id="qtyInput" value="1" min="1"
                                        max="{{ $product->stock }}" readonly class="cyber-qty-input">
                                    <button type="button" class="cyber-qty-btn" onclick="updateQty(1)">+</button>
                                </div>
                                <span style="margin-left: auto; font-size: 0.85rem; color: var(--text-muted);">
                                    {{ __('messages.total_label') }} <strong id="totalPriceCalc"
                                        style="color: var(--accent-primary);">৳{{ number_format($product->display_price, 2) }}</strong>
                                </span>
                            </div>

                            <div class="cyber-cta-buttons" style="display: flex; gap: 12px; align-items: stretch;">
                                <button type="submit" class="btn-cyber-primary" style="flex: 1;">
                                    <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                        stroke-width="2.5">
                                        <circle cx="9" cy="21" r="1"></circle>
                                        <circle cx="20" cy="21" r="1"></circle>
                                        <path d="M1 1h4l2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                                    </svg>
                                    <span>{{ __('messages.order_now_cod') }}</span>
                                </button>
                                <button type="button" class="btn-cyber-wishlist {{ $isInWishlist ? 'in-wishlist' : '' }}"
                                    onclick="toggleWishlist({{ $product->id }}, this)"
                                    title="{{ $isInWishlist ? __('messages.remove_from_wishlist') : __('messages.add_to_wishlist') }}"
                                    style="padding: 0 16px; border: 1px solid var(--border-color); background: var(--bg-card); border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; color: {{ $isInWishlist ? '#ef4444' : 'var(--text-primary)' }}; cursor: pointer; transition: all 0.2s ease; min-width: 56px;">
                                    <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2"
                                        fill="{{ $isInWishlist ? 'currentColor' : 'none' }}">
                                        <path
                                            d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z">
                                        </path>
                                    </svg>
                                </button>
                            </div>

                            {{-- INSTANT DELIVERY & LIVE BD DELIVERY DATE ESTIMATOR --}}
                            <div class="product-delivery-reassurance cro-free-delivery-box" style="margin-top: 10px; margin-bottom: 0; font-size: 0.79rem; color: var(--text-secondary); display: flex; flex-direction: column; gap: 6px;">
                                <div style="display: flex; flex-wrap: wrap; gap: 6px 14px; align-items: center;">
                                    <span>
                                        🚚 {{ __('messages.delivery_label') }}
                                        <strong style="color: {{ $deliveryFee <= 0 ? 'var(--success)' : 'var(--text-primary)' }};">
                                            {{ $deliveryFee <= 0 ? __('messages.free_upper') : '৳' . number_format($deliveryFee, 0) }}
                                        </strong>
                                        @if(($freeDeliveryThreshold ?? 0) > 0 && $product->display_price < $freeDeliveryThreshold && $deliveryFee > 0)
                                            <span style="color: var(--success); font-weight: 700;">({{ app()->getLocale() === 'bn' ? __('messages.free_over', ['amount' => number_format($freeDeliveryThreshold, 0)]) : __('messages.free_over') . ' ৳' . number_format($freeDeliveryThreshold, 0) }})</span>
                                        @endif
                                    </span>
                                    <span>⚡ {{ __('messages.express_1_3_days') }}</span>
                                    <span>🛡️ {{ __('messages.check_and_pay') }}</span>
                                </div>
                                <div class="live-delivery-eta" style="font-size: 0.76rem; color: var(--accent-primary); font-weight: 700;">
                                    📅 {{ __('messages.estimated_delivery_prefix') }} <span>{{ $etaStart }} – {{ $etaEnd }}</span>
                                    <span style="color: var(--text-muted); font-weight: 500;">({{ __('messages.delivery_dhaka_range') }})</span>
                                </div>
                            </div>
                        </form>
                    @else
                        <div style="margin-bottom: 24px; display: flex; gap: 12px;">
                            <button type="button" class="btn btn-outline btn-lg" disabled
                                style="flex: 1; opacity: 0.6; cursor: not-allowed;">
                                {{ __('messages.currently_out_of_stock') }}
                            </button>
                            <button type="button" class="btn-cyber-wishlist {{ $isInWishlist ? 'in-wishlist' : '' }}"
                                onclick="toggleWishlist({{ $product->id }}, this)" title="{{ __('messages.add_to_wishlist') }}"
                                style="padding: 0 16px; border: 1px solid var(--border-color); background: var(--bg-card); border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; color: {{ $isInWishlist ? '#ef4444' : 'var(--text-primary)' }}; cursor: pointer; transition: all 0.2s ease; min-width: 56px;">
                                <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2"
                                    fill="{{ $isInWishlist ? 'currentColor' : 'none' }}">
                                    <path
                                        d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z">
                                    </path>
                                </svg>
                            </button>
                        </div>
                    @endif

                    @php
                        $buyWaEnabled = ($settings['buy_via_whatsapp_enabled'] ?? '1') === '1';
                        $rawBuyWaNum = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
                        $buyWaDigits = preg_replace('/[^0-9]/', '', $rawBuyWaNum);
                        if (strlen($buyWaDigits) === 11 && str_starts_with($buyWaDigits, '01')) {
                            $buyWaDigits = '88' . $buyWaDigits;
                        }
                        $showBuyWhatsapp = $buyWaEnabled && $buyWaDigits !== '';
                        $rawBuyWaLabel = trim((string) ($settings['buy_via_whatsapp_label'] ?? ''));
                        $buyWaLabel = ($rawBuyWaLabel === '' || (app()->getLocale() === 'bn' && strcasecmp($rawBuyWaLabel, 'Buy via WhatsApp') === 0))
                            ? __('messages.buy_via_whatsapp')
                            : $rawBuyWaLabel;
                        $buyWaTemplate = trim((string) ($settings['buy_via_whatsapp_message'] ?? ''))
                            ?: "Assalamu Alaikum! I want to order:\nProduct: {product_name}\nQty: {qty}\nTotal: ৳{total}\nLink: {product_url}";

                        $buyMsgEnabled = ($settings['buy_via_messenger_enabled'] ?? '1') === '1';
                        $rawBuyMsgUser = trim((string) ($settings['messenger_username'] ?? ''));
                        $showBuyMessenger = $buyMsgEnabled && $rawBuyMsgUser !== '';
                        $rawBuyMsgLabel = trim((string) ($settings['buy_via_messenger_label'] ?? ''));
                        $buyMsgLabel = ($rawBuyMsgLabel === '' || (app()->getLocale() === 'bn' && strcasecmp($rawBuyMsgLabel, 'Buy via Messenger') === 0))
                            ? __('messages.buy_via_messenger')
                            : $rawBuyMsgLabel;
                        $buyMsgBaseUrl = '';
                        if ($showBuyMessenger) {
                            $buyMsgBaseUrl = preg_match('/^https?:\/\//i', $rawBuyMsgUser)
                                ? rtrim($rawBuyMsgUser, '/')
                                : ('https://m.me/' . ltrim($rawBuyMsgUser, '@/'));
                        }
                    @endphp
                    @if($showBuyWhatsapp || $showBuyMessenger)
                        <div class="product-direct-chat-buy" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 10px; margin: 0 0 18px;">
                            @if($showBuyWhatsapp)
                                <button type="button" id="btnBuyViaWhatsapp" onclick="orderProductViaChat('whatsapp')" class="btn-chat-wa">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12.031 2C6.506 2 2.01 6.495 2.01 12.02c0 1.766.462 3.49 1.34 5.012L2 22l5.107-1.339a9.975 9.975 0 0 0 4.924 1.298h.004c5.524 0 10.02-4.496 10.02-10.02C22.055 6.495 17.556 2 12.031 2zm5.828 14.172c-.246.693-1.437 1.326-1.983 1.404-.503.073-1.158.105-1.872-.123-.434-.138-.99-.322-1.703-.63-2.997-1.294-4.953-4.324-5.102-4.524-.149-.199-1.216-1.617-1.216-3.085 0-1.468.769-2.189 1.041-2.487.272-.298.594-.372.792-.372.199 0 .397.002.57.011.183.009.429-.07.671.512.248.596.843 2.063.917 2.212.075.149.124.323.025.522-.099.199-.149.323-.298.497-.149.174-.313.389-.447.522-.149.149-.304.311-.131.609.174.298.773 1.275 1.66 2.066 1.14 1.017 2.102 1.332 2.4 1.481.298.149.472.124.646-.075.174-.199.745-.87.944-1.168.199-.298.397-.248.67-.149.273.099 1.738.82 2.036.969.298.149.497.224.571.348.074.124.074.72-.172 1.413z"/></svg>
                                    <span>{{ $buyWaLabel }}</span>
                                </button>
                            @endif
                            @if($showBuyMessenger)
                                <button type="button" id="btnBuyViaMessenger" onclick="orderProductViaChat('messenger')" class="btn-chat-msg">
                                    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2C6.36 2 2 6.13 2 11.7c0 2.91 1.19 5.44 3.14 7.17.16.14.26.35.27.57l.05 1.78c.02.57.61.94 1.13.71l1.98-.87c.17-.08.36-.1.55-.06.91.25 1.87.38 2.88.38 5.64 0 10-4.13 10-9.7C22 6.13 17.64 2 12 2zm5.89 7.56-2.93 4.65c-.47.74-1.47.92-2.17.4l-2.34-1.76a.6.6 0 0 0-.72 0l-3.16 2.4c-.42.32-.97-.18-.69-.63l2.93-4.65c.47-.74 1.47-.92 2.17-.4l2.34 1.76a.6.6 0 0 0 .72 0l3.16-2.4c.42-.32.97.18.69.63z"/></svg>
                                    <span>{{ $buyMsgLabel }}</span>
                                </button>
                            @endif
                        </div>
                        <script>
                            function orderProductViaChat(channel) {
                                const qtyEl = document.getElementById('qtyInput');
                                const qty = Math.max(1, parseInt(qtyEl ? qtyEl.value : '1', 10) || 1);
                                const unitPrice = {{ (float) $product->display_price }};
                                const total = (unitPrice * qty).toFixed(0);
                                const selectedBottleEl = document.querySelector('#productAddToCartForm input[name="bottle_type"]:checked')
                                    || document.querySelector('#productAddToCartForm input[type="hidden"][name="bottle_type"]');
                                const selectedBottleType = selectedBottleEl ? selectedBottleEl.value : null;
                                const bottleTypeText = selectedBottleType === 'roll_on' ? 'Roll-on' : (selectedBottleType === 'spray' ? 'Spray' : '');
                                const productDisplayName = bottleTypeText === 'Roll-on'
                                    ? (@json($product->name) + ' [Roll-on]')
                                    : @json($product->name);
                                const template = @json($buyWaTemplate);
                                let message = template
                                    .replace(/\{product_name\}/g, productDisplayName)
                                    .replace(/\{price\}/g, unitPrice.toFixed(0))
                                    .replace(/\{qty\}/g, String(qty))
                                    .replace(/\{total\}/g, total)
                                    .replace(/\{product_url\}/g, window.location.href);
                                if (bottleTypeText) {
                                    message += `\nBottle Type: ${bottleTypeText}`;
                                }

                                // Track deduplicated Meta Pixel + Server CAPI Contact event for WhatsApp/Messenger buyers
                                try {
                                    const chatEventId = 'chat_' + channel + '_{{ $product->id }}_' + Date.now() + '_' + Math.floor(Math.random() * 10000);
                                    if (typeof window.nwkTrackTaste === 'function') {
                                        window.nwkTrackTaste({ productId: {{ (int) $product->id }}, weight: 5 });
                                    }
                                    if (typeof fbq === 'function') {
                                        fbq('track', 'Contact', {
                                            content_name: @json($product->name),
                                            content_ids: ['{{ $product->id }}'],
                                            contents: [{ id: '{{ $product->id }}', quantity: qty, item_price: unitPrice }],
                                            content_type: 'product',
                                            value: Number(total),
                                            currency: 'BDT',
                                            contact_channel: channel
                                        }, { eventID: chatEventId });
                                    }
                                    fetch('{{ route("api.meta.chat-order") }}', {
                                        method: 'POST',
                                        keepalive: true,
                                        headers: Object.assign({
                                            'Content-Type': 'application/json',
                                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                                            'Accept': 'application/json'
                                        }, window.sendMetaHeaders ? window.sendMetaHeaders() : {}),
                                        body: JSON.stringify({
                                            channel: channel,
                                            event_id: chatEventId,
                                            product_id: '{{ $product->id }}',
                                            product_name: @json($product->name),
                                            value: Number(total),
                                            quantity: qty
                                        })
                                    }).catch(() => {});
                                } catch (e) {}

                                if (channel === 'whatsapp') {
                                    const waUrl = 'https://wa.me/{{ $buyWaDigits }}?text=' + encodeURIComponent(message);
                                    window.open(waUrl, '_blank', 'noopener');
                                } else if (channel === 'messenger') {
                                    if (navigator.clipboard && navigator.clipboard.writeText) {
                                        navigator.clipboard.writeText(message).catch(() => {});
                                    }
                                    if (typeof showToast === 'function') {
                                        showToast(@json(__('messages.order_details_copied')), 'info');
                                    }
                                    const sep = '{{ $buyMsgBaseUrl }}'.includes('?') ? '&' : '?';
                                    const msgUrl = '{{ $buyMsgBaseUrl }}' + sep + 'text=' + encodeURIComponent(message);
                                    window.open(msgUrl, '_blank', 'noopener');
                                }
                            }
                        </script>
                    @endif

                    @if(($settings['custom_combo_enabled'] ?? '1') === '1')
                        <div class="product-custom-combo-cta-wrap">
                            <a href="{{ route('custom-combo.index') }}" class="btn-custom-combo-cta">
                                <span class="combo-cta-icon">🧪</span>
                                <span class="combo-cta-text">
                                    <strong>{{ app()->getLocale() === 'bn' ? __('messages.customise_combo_title') : (!empty($settings['custom_combo_section_title']) ? $settings['custom_combo_section_title'] : __('messages.customise_combo')) }}</strong>
                                    <small>{{ __('messages.combo_cta_sub') }}</small>
                                </span>
                                <span class="combo-cta-arrow">→</span>
                            </a>
                        </div>
                    @endif

                    {{-- TRUST BADGES MATRIX (DESKTOP) --}}
                    <div class="cyber-trust-matrix cyber-trust-matrix-desktop">
                        <div class="cyber-trust-card">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                                <line x1="1" y1="10" x2="23" y2="10"></line>
                            </svg>
                            <span>{{ __('messages.cash_on_delivery') }}</span>
                        </div>
                        <div class="cyber-trust-card">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path>
                            </svg>
                            <span>{{ __('messages.express_delivery') }}</span>
                        </div>
                        <div class="cyber-trust-card">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                            </svg>
                            <span>{{ __('messages.long_lasting_inspired') }}</span>
                        </div>
                    </div>

                </div>
            </div>

            {{-- 2.5 INCLUDED SINGLE PERFUMES LIST (FOR COMBO PRODUCTS) --}}
            @if($includedPerfumes->count() > 0)
                <div class="combo-included-section">
                    <div class="combo-included-header">
                        <h3>🧴 {{ __('messages.included_perfumes_title') }} ({{ $includedPerfumes->sum(fn($i) => max(1, (int) ($i->pivot->quantity ?? 1))) }} {{ __('messages.pcs') }})</h3>
                        <p>{{ __('messages.included_perfumes_sub') }}</p>
                    </div>
                    <div class="combo-included-grid">
                        @foreach($includedPerfumes as $cItem)
                            @php
                                $cQty = max(1, (int) ($cItem->pivot->quantity ?? 1));
                                $cMl = $cItem->ml_label;
                                $cImgUrl = !empty($cItem->image) ? asset('uploads/' . $cItem->image) : null;
                            @endphp
                            <a href="{{ route('product.show', $cItem->slug) }}" class="combo-included-card">
                                <div class="combo-included-thumb">
                                    @if($cImgUrl)
                                        <img src="{{ $cImgUrl }}" alt="{{ $cItem->name }}" loading="lazy">
                                    @else
                                        <span class="combo-included-placeholder">🧴</span>
                                    @endif
                                    @if($cQty > 1)
                                        <span class="combo-included-qty">×{{ $cQty }}</span>
                                    @endif
                                </div>
                                <div class="combo-included-info">
                                    <div class="combo-included-name">{{ $cItem->translated_name }}</div>
                                    <div class="combo-included-meta">
                                        @if($cMl)
                                            <span class="combo-included-ml">{{ $cMl }}</span>
                                        @endif
                                        <span class="combo-included-link">{{ __('messages.view_arrow') }}</span>
                                    </div>
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- 3. FUTURISTIC TABS & SPECIFICATIONS STATION --}}
            @php
                $screenshotReviews = $screenshotReviews ?? collect();
                $screenshotItems = $screenshotReviews->map(function ($shot) {
                    return [
                        'url' => asset('uploads/' . $shot->image),
                        'caption' => $shot->caption ?? '',
                    ];
                })->values()->all();
            @endphp
            <div class="cyber-tabs-station" id="productTabsStation">
                <div class="cyber-tabs-nav">
                    <button type="button" id="tabBtn-desc" class="cyber-tab-btn active" onclick="switchCyberTab('desc', this)">
                        {{ __('messages.tab_description') }}
                    </button>
                    <button type="button" id="tabBtn-screenshots" class="cyber-tab-btn" onclick="switchCyberTab('screenshots', this)">
                        {{ __('messages.tab_screenshot_reviews') }} ({{ $screenshotReviews->count() }})
                    </button>
                    <button type="button" id="tabBtn-reviews" class="cyber-tab-btn" onclick="switchCyberTab('reviews', this)">
                        {{ __('messages.tab_reviews') }} ({{ $product->reviews ? $product->reviews->count() : 0 }})
                    </button>
                    <button type="button" id="tabBtn-specs" class="cyber-tab-btn" onclick="switchCyberTab('specs', this)">
                        {{ __('messages.tab_specifications') }}
                    </button>
                </div>

                {{-- TAB 1: DESCRIPTION --}}
                <div class="cyber-tab-content active" id="tab-desc">
                    @if($product->translated_description)
                        <div class="product-description-content" style="line-height: 1.85; font-size: 0.98rem;">
                            {!! nl2br(e($product->translated_description)) !!}
                        </div>
                    @else
                        <div style="padding: 40px 0; text-align: center; color: var(--text-muted);">
                            {{ __('messages.no_description_yet') }}
                        </div>
                    @endif
                </div>

                {{-- TAB 2: REVIEWS --}}
                <div class="cyber-tab-content" id="tab-reviews">
                    @if($product->reviews && $product->reviews->count() > 0)
                        <div class="cyber-reviews-grid">
                            @foreach($product->reviews as $review)
                                <div class="cyber-review-card">
                                    <div class="cyber-review-header">
                                        <div class="cyber-review-author">
                                            <div class="cyber-avatar">
                                                {{ strtoupper(substr($review->customer_name, 0, 1)) }}
                                            </div>
                                            <div>
                                                <strong
                                                    style="display: block; color: var(--text-primary);">{{ $review->customer_name }}</strong>
                                                <span
                                                    style="font-size: 0.78rem; color: var(--text-muted);">{{ $review->created_at->format('M d, Y') }}</span>
                                            </div>
                                        </div>
                                        <div class="cyber-stars">
                                            {{ str_repeat('★', $review->rating) }}{{ str_repeat('☆', 5 - $review->rating) }}
                                        </div>
                                    </div>
                                    <p style="color: var(--text-secondary); font-size: 0.94rem; line-height: 1.6;">
                                        "{{ $review->review_text }}"
                                    </p>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div style="padding: 28px 0 20px; text-align: center;">
                            <div style="font-size: 2.5rem; margin-bottom: 10px;">⭐</div>
                            <h3 style="margin-bottom: 6px; font-weight: 700;">{{ __('messages.no_reviews_yet') }}</h3>
                            <p style="color: var(--text-muted);">{{ __('messages.be_first_review') }}</p>
                        </div>
                    @endif

                    {{-- GENUINE CUSTOMER REVIEW SUBMISSION FORM --}}
                    <div style="margin-top: 28px; padding: 22px; border-radius: 14px; background: var(--bg-secondary); border: 1px solid var(--border-color);">
                        <h3 style="margin: 0 0 6px; font-size: 1.08rem; font-weight: 700; color: var(--text-primary);">✍️ {{ __('messages.write_a_review') }}</h3>
                        <p style="margin: 0 0 16px; font-size: 0.82rem; color: var(--text-muted);">{{ __('messages.review_moderation_note') }}</p>
                        <form action="{{ route('product.reviews.submit', $product->slug) }}" method="POST" style="display: flex; flex-direction: column; gap: 14px;">
                            @csrf
                            <div style="display:none;" aria-hidden="true">
                                <input type="text" name="website" value="" tabindex="-1" autocomplete="off">
                            </div>
                            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap: 12px;">
                                <div>
                                    <label for="revCustomerName" style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:6px; color:var(--text-primary);">{{ __('messages.your_name') }} *</label>
                                    <input type="text" id="revCustomerName" name="customer_name" required minlength="2" maxlength="80" value="{{ old('customer_name', auth()->user()->name ?? '') }}" placeholder="{{ __('messages.review_name_placeholder') }}" class="form-control">
                                    @error('customer_name') <div class="form-error">{{ $message }}</div> @enderror
                                </div>
                                <div>
                                    <label for="revRating" style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:6px; color:var(--text-primary);">{{ __('messages.your_rating') }} *</label>
                                    <select id="revRating" name="rating" required class="form-control">
                                        <option value="5" {{ old('rating', '5') == '5' ? 'selected' : '' }}>★★★★★ (5/5)</option>
                                        <option value="4" {{ old('rating') == '4' ? 'selected' : '' }}>★★★★☆ (4/5)</option>
                                        <option value="3" {{ old('rating') == '3' ? 'selected' : '' }}>★★★☆☆ (3/5)</option>
                                        <option value="2" {{ old('rating') == '2' ? 'selected' : '' }}>★★☆☆☆ (2/5)</option>
                                        <option value="1" {{ old('rating') == '1' ? 'selected' : '' }}>★☆☆☆☆ (1/5)</option>
                                    </select>
                                    @error('rating') <div class="form-error">{{ $message }}</div> @enderror
                                </div>
                            </div>
                            <div>
                                <label for="revText" style="display:block; font-size:0.82rem; font-weight:600; margin-bottom:6px; color:var(--text-primary);">{{ __('messages.tab_reviews') }} *</label>
                                <textarea id="revText" name="review_text" rows="3" required minlength="8" maxlength="1000" placeholder="{{ __('messages.review_text_placeholder') }}" class="form-control">{{ old('review_text') }}</textarea>
                                @error('review_text') <div class="form-error">{{ $message }}</div> @enderror
                            </div>
                            <div>
                                <button type="submit" class="btn btn-primary" style="padding: 10px 22px; font-weight: 700;">{{ __('messages.submit_review') }}</button>
                            </div>
                        </form>
                    </div>
                </div>

                {{-- TAB 2.5: GLOBAL SCREENSHOT REVIEWS (GRID VIEW) --}}
                <div class="cyber-tab-content" id="tab-screenshots">
                    @if($screenshotReviews->count() > 0)
                        <div class="cyber-screenshots-grid">
                            @foreach($screenshotReviews as $shot)
                                <button type="button" class="cyber-screenshot-card"
                                    onclick="openScreenshotLightbox({{ $loop->index }})"
                                    aria-label="Open screenshot review {{ $loop->iteration }}">
                                    <div class="cyber-screenshot-thumb">
                                        <img src="{{ asset('uploads/' . $shot->image) }}"
                                            alt="{{ $shot->caption ?: 'Customer Screenshot Review ' . $loop->iteration }}"
                                            loading="lazy" decoding="async">
                                        <span class="cyber-screenshot-zoom-hint" aria-hidden="true">
                                            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                                                stroke-width="2.2">
                                                <path d="M15 3h6v6M14 10l7-7M9 21H3v-6M10 14l-7 7"></path>
                                            </svg>
                                        </span>
                                    </div>
                                    @if($shot->caption)
                                        <div class="cyber-screenshot-caption">{{ $shot->caption }}</div>
                                    @endif
                                </button>
                            @endforeach
                        </div>
                    @else
                        <div style="padding: 40px 0; text-align: center;">
                            <div style="font-size: 3rem; margin-bottom: 12px;">📸</div>
                            <h3 style="margin-bottom: 6px; font-weight: 700;">{{ __('messages.no_screenshots_yet') }}</h3>
                            <p style="color: var(--text-muted);">{{ __('messages.screenshots_placeholder') }}</p>
                        </div>
                    @endif
                </div>

                {{-- TAB 3: SPECIFICATIONS --}}
                <div class="cyber-tab-content" id="tab-specs">
                    <div class="cyber-spec-matrix">
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_product_name') }}</span>
                            <span class="cyber-spec-val">{{ $product->name }}</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_category') }}</span>
                            <span class="cyber-spec-val">{{ $product->category->translated_name ?? 'General' }}</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.bottle_type_label') }}</span>
                            <span class="cyber-spec-val">
                                @if($bottleTypeOption === 'both')
                                    {{ __('messages.bottle_type_spec_both') }}
                                @elseif($bottleTypeOption === 'roll_on')
                                    {{ __('messages.bottle_type_spec_roll_on_only') }}
                                @else
                                    {{ __('messages.bottle_type_spec_spray_only') }}
                                @endif
                            </span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_stock_status') }}</span>
                            <span class="cyber-spec-val"
                                style="color: {{ $product->isInStock() ? 'var(--success)' : 'var(--danger)' }};">
                                {{ $product->isInStock() ? __('messages.in_stock') . ' (' . $product->stock . ' ' . __('messages.units') . ')' : __('messages.out_of_stock') }}
                            </span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_payment_options') }}</span>
                            <span class="cyber-spec-val" style="color: var(--success);">{{ __('messages.cash_on_delivery') }}</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_delivery_info') }}</span>
                            <span class="cyber-spec-val">
                                {{ $deliveryFee <= 0 ? __('messages.free_delivery') : '৳' . number_format($deliveryFee, 0) . ' ' . __('messages.nationwide') }}
                                @if(($freeDeliveryThreshold ?? 0) > 0 && $deliveryFee > 0)
                                    ({{ app()->getLocale() === 'bn' ? __('messages.free_over', ['amount' => number_format($freeDeliveryThreshold, 0)]) : __('messages.free_over') . ' ৳' . number_format($freeDeliveryThreshold, 0) }})
                                @endif
                            </span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">{{ __('messages.spec_product_id') }}</span>
                            <span
                                class="cyber-spec-val">{{ $settings['product_id_prefix'] ?? 'NAWARIKA' }}-{{ str_pad($product->id, 5, '0', STR_PAD_LEFT) }}</span>
                        </div>
                    </div>
                </div>
            </div>

            {{-- TRUST BADGES MATRIX (MOBILE: Displayed Under Description / Tabs Station) --}}
            <div class="cyber-trust-matrix cyber-trust-matrix-mobile">
                <div class="cyber-trust-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="1" y="4" width="22" height="16" rx="2" ry="2"></rect>
                        <line x1="1" y1="10" x2="23" y2="10"></line>
                    </svg>
                    <span>{{ __('messages.cash_on_delivery') }}</span>
                </div>
                <div class="cyber-trust-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path>
                    </svg>
                    <span>{{ __('messages.express_delivery') }}</span>
                </div>
                <div class="cyber-trust-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    <span>{{ __('messages.authentic_100') }}</span>
                </div>
            </div>

            {{-- 4. RELATED / SIMILAR PRODUCTS CYBER SECTION --}}
            @if(isset($relatedProducts) && $relatedProducts->count() > 0)
                <section style="margin-top: 60px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px; flex-wrap: wrap; gap: 10px;">
                        <div>
                            <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-primary); letter-spacing: -0.5px; margin: 0;">
                                {!! __('messages.similar_perfumes_title') !!}
                            </h2>
                            <p style="margin: 4px 0 0; font-size: 0.85rem; color: var(--text-muted);">
                                {{ __('messages.similar_perfumes_sub') }}
                            </p>
                        </div>
                        <a href="{{ route('shop', array_filter(['gender' => $product->gender])) }}"
                            style="font-size: 0.85rem; font-weight: 700; color: var(--accent-primary); text-decoration: none;">
                            {{ __('messages.explore_similar') }}
                        </a>
                    </div>

                    <div class="product-grid">
                        @foreach($relatedProducts as $related)
                            <div class="product-card">
                                <a href="{{ route('product.show', $related->slug) }}" class="product-card-image">
                                    @if($related->image)
                                        <img src="{{ asset('uploads/' . $related->image) }}" alt="{{ $related->name }}" loading="lazy" decoding="async">
                                    @else
                                        <div class="img-placeholder">🛍️</div>
                                    @endif
                                    @if($related->isOnSale())
                                        <span class="product-card-badge badge-sale">-{{ $related->discount_percent }}%</span>
                                    @endif
                                </a>
                                <div class="product-card-body product-card-body-pad">
                                    <div style="display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px;">
                                        @if($related->similarity_reason)
                                            <span class="pill-badge pill-size" style="font-size: 0.65rem; padding: 2px 7px;">
                                                ✨ {{ $related->similarity_reason }}
                                            </span>
                                        @endif
                                        @if($related->ml_label)
                                            <span class="pill-badge pill-note" style="font-size: 0.65rem; padding: 2px 7px;">
                                                {{ $related->ml_label }}
                                            </span>
                                        @endif
                                    </div>
                                    <h3 class="product-card-title" style="margin-bottom: 6px; font-size: 0.98rem;">
                                        <a href="{{ route('product.show', $related->slug) }}">{{ $related->translated_name }}</a>
                                    </h3>
                                    <div class="product-card-price" style="margin-bottom: 12px;">
                                        <span class="price-current">৳{{ number_format($related->display_price, 2) }}</span>
                                        @if($related->isOnSale())
                                            <span class="price-original">৳{{ number_format($related->price, 2) }}</span>
                                        @endif
                                    </div>
                                    <form action="{{ route('cart.add', $related->id) }}" method="POST" style="margin-top: auto;">
                                        @csrf
                                        <input type="hidden" name="quantity" value="1">
                                        <button type="submit" class="btn btn-outline btn-block btn-sm product-card-cta-btn">
                                            {{ __('messages.buy') }}
                                        </button>
                                    </form>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </section>
            @endif

        </div>
    </div>

    {{-- 5. FULLSCREEN LIGHTBOX MODAL --}}
    <div class="cyber-lightbox" id="cyberLightbox" onclick="if(event.target === this) closeLightbox()">
        <div class="lightbox-counter" id="lightboxCounter" style="display: none;"></div>
        <button type="button" class="lightbox-close-btn" onclick="closeLightbox()" aria-label="Close modal">&times;</button>

        <button type="button" class="lightbox-nav lightbox-prev" id="lightboxPrevBtn" onclick="navLightbox(-1)"
            aria-label="Previous media" style="display: none;">‹</button>
        <button type="button" class="lightbox-nav lightbox-next" id="lightboxNextBtn" onclick="navLightbox(1)"
            aria-label="Next media" style="display: none;">›</button>

        <div class="lightbox-content" id="lightboxContent">
            {{-- Injected dynamically --}}
        </div>
        <div class="lightbox-caption" id="lightboxCaption" style="display: none;"></div>
    </div>

    {{-- 6. STICKY MOBILE BOTTOM ORDER BAR (CRO FOR MOBILE AD TRAFFIC — THEME AWARE) --}}
    @if($product->isInStock())
        <div class="mobile-sticky-order-bar" id="mobileStickyOrderBar" aria-label="Quick order bar">
            <div style="min-width: 0; flex: 1;">
                <div style="font-size: 0.74rem; color: var(--text-muted); white-space: nowrap; overflow: hidden; text-overflow: ellipsis;">
                    {{ $product->translated_name }}
                </div>
                <div style="font-size: 1.05rem; font-weight: 800; color: var(--accent-primary); line-height: 1.2;" id="stickyMobilePrice">
                    ৳{{ number_format($product->display_price, 0) }}
                </div>
            </div>
            @if(!empty($showBuyWhatsapp))
                <button type="button" onclick="orderProductViaChat('whatsapp')" aria-label="Order via WhatsApp" class="btn-chat-wa"
                    style="width: 44px; height: 44px; padding: 0; border-radius: 10px; flex-shrink: 0;">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M12.031 2C6.506 2 2.01 6.495 2.01 12.02c0 1.766.462 3.49 1.34 5.012L2 22l5.107-1.339a9.975 9.975 0 0 0 4.924 1.298h.004c5.524 0 10.02-4.496 10.02-10.02C22.055 6.495 17.556 2 12.031 2zm5.828 14.172c-.246.693-1.437 1.326-1.983 1.404-.503.073-1.158.105-1.872-.123-.434-.138-.99-.322-1.703-.63-2.997-1.294-4.953-4.324-5.102-4.524-.149-.199-1.216-1.617-1.216-3.085 0-1.468.769-2.189 1.041-2.487.272-.298.594-.372.792-.372.199 0 .397.002.57.011.183.009.429-.07.671.512.248.596.843 2.063.917 2.212.075.149.124.323.025.522-.099.199-.149.323-.298.497-.149.174-.313.389-.447.522-.149.149-.304.311-.131.609.174.298.773 1.275 1.66 2.066 1.14 1.017 2.102 1.332 2.4 1.481.298.149.472.124.646-.075.174-.199.745-.87.944-1.168.199-.298.397-.248.67-.149.273.099 1.738.82 2.036.969.298.149.497.224.571.348.074.124.074.72-.172 1.413z"/></svg>
                </button>
            @endif
            <button type="button" onclick="triggerStickyOrderNow()"
                style="padding: 12px 18px; border-radius: 10px; border: none; background: var(--accent-gradient, linear-gradient(135deg, #6366f1, #8b5cf6)); color: #fff; font-weight: 800; font-size: 0.9rem; white-space: nowrap; cursor: pointer; flex-shrink: 0;">
                {{ __('messages.order_now_cod_short') }}
            </button>
        </div>
    @endif
@endsection

@push('scripts')
    <script>
        // Media & Screenshot Lists JSON from Blade
        const mediaItems = @json($mediaList);
        const screenshotItems = @json($screenshotItems);
        let currentMediaIndex = 0;
        let currentScreenshotIndex = 0;
        let activeLightboxMode = 'media'; // 'media' | 'screenshots'
        const unitPrice = {{ $product->display_price }};

        function switchMedia(index) {
            if (!mediaItems || !mediaItems[index]) return;
            currentMediaIndex = index;
            const media = mediaItems[index];

            const viewport = document.getElementById('mainViewport');
            const badgeText = document.getElementById('badgeText');

            // Update Media Element
            if (media.type === 'image') {
                viewport.innerHTML = `<img src="${media.url}" alt="{{ e($product->name) }}" id="mainMediaElement">`;
            } else {
                viewport.innerHTML = `<video src="${media.url}" controls autoplay loop muted id="mainMediaElement"></video>`;
            }

            // Update Badge
            if (badgeText) {
                badgeText.textContent = `${media.type.toUpperCase()} ${String(index + 1).padStart(2, '0')} / ${String(mediaItems.length).padStart(2, '0')}`;
            }

            // Update active thumbnail
            const thumbs = document.querySelectorAll('.cyber-thumb-item');
            thumbs.forEach((t, i) => {
                if (i === index) t.classList.add('active');
                else t.classList.remove('active');
            });
        }

        function renderLightboxState(items, index, isScreenshot = false) {
            const modal = document.getElementById('cyberLightbox');
            const content = document.getElementById('lightboxContent');
            const prevBtn = document.getElementById('lightboxPrevBtn');
            const nextBtn = document.getElementById('lightboxNextBtn');
            const counter = document.getElementById('lightboxCounter');
            const captionEl = document.getElementById('lightboxCaption');

            const item = items[index];
            if (!item) return;

            if (isScreenshot || item.type === 'image') {
                const altText = isScreenshot ? (item.caption || 'Customer Screenshot Review') : @json($product->name);
                content.innerHTML = '';
                const img = document.createElement('img');
                img.src = item.url;
                img.alt = altText;
                content.appendChild(img);
            } else {
                content.innerHTML = '';
                const vid = document.createElement('video');
                vid.src = item.url;
                vid.controls = true;
                vid.autoplay = true;
                vid.loop = true;
                content.appendChild(vid);
            }

            const hasMultiple = items.length > 1;
            if (prevBtn) prevBtn.style.display = hasMultiple ? 'flex' : 'none';
            if (nextBtn) nextBtn.style.display = hasMultiple ? 'flex' : 'none';

            if (counter) {
                counter.textContent = `${index + 1} / ${items.length}`;
                counter.style.display = items.length > 0 ? 'block' : 'none';
            }

            if (captionEl) {
                if (isScreenshot && item.caption) {
                    captionEl.textContent = item.caption;
                    captionEl.style.display = 'block';
                } else {
                    captionEl.textContent = '';
                    captionEl.style.display = 'none';
                }
            }

            modal.classList.add('active');
            document.body.style.overflow = 'hidden';
        }

        // Lightbox Controls (Product Media)
        function openLightbox() {
            if (!mediaItems || mediaItems.length === 0) return;
            activeLightboxMode = 'media';
            renderLightboxState(mediaItems, currentMediaIndex, false);
        }

        // Lightbox Controls (Global Screenshot Reviews)
        function openScreenshotLightbox(index) {
            if (!screenshotItems || screenshotItems.length === 0) return;
            activeLightboxMode = 'screenshots';
            currentScreenshotIndex = Math.max(0, Math.min(index, screenshotItems.length - 1));
            renderLightboxState(screenshotItems, currentScreenshotIndex, true);
        }

        function closeLightbox() {
            const modal = document.getElementById('cyberLightbox');
            modal.classList.remove('active');
            document.body.style.overflow = '';
            document.getElementById('lightboxContent').innerHTML = '';
        }

        function navLightbox(delta) {
            if (activeLightboxMode === 'screenshots') {
                if (!screenshotItems || screenshotItems.length <= 1) return;
                currentScreenshotIndex = (currentScreenshotIndex + delta + screenshotItems.length) % screenshotItems.length;
                renderLightboxState(screenshotItems, currentScreenshotIndex, true);
                return;
            }

            if (!mediaItems || mediaItems.length <= 1) return;
            let newIndex = (currentMediaIndex + delta + mediaItems.length) % mediaItems.length;
            switchMedia(newIndex);
            renderLightboxState(mediaItems, currentMediaIndex, false);
        }

        // Keyboard & Touch Swipe support for Lightbox
        document.addEventListener('keydown', function (e) {
            const modal = document.getElementById('cyberLightbox');
            if (!modal || !modal.classList.contains('active')) return;
            if (e.key === 'Escape') closeLightbox();
            if (e.key === 'ArrowLeft') navLightbox(-1);
            if (e.key === 'ArrowRight') navLightbox(1);
        });

        let lightboxTouchStartX = 0;
        const cyberLightboxEl = document.getElementById('cyberLightbox');
        if (cyberLightboxEl) {
            cyberLightboxEl.addEventListener('touchstart', function (e) {
                if (e.changedTouches && e.changedTouches.length > 0) {
                    lightboxTouchStartX = e.changedTouches[0].clientX;
                }
            }, { passive: true });

            cyberLightboxEl.addEventListener('touchend', function (e) {
                if (!cyberLightboxEl.classList.contains('active')) return;
                if (e.changedTouches && e.changedTouches.length > 0) {
                    const diffX = e.changedTouches[0].clientX - lightboxTouchStartX;
                    if (Math.abs(diffX) > 45) {
                        navLightbox(diffX < 0 ? 1 : -1);
                    }
                }
            }, { passive: true });
        }

        // Bottle Type Selector (Spray / Roll-on for 6ml & 15ml)
        function syncProductBottleType(radioEl) {
            const container = document.getElementById('productBottleTypeSelector');
            if (!container || !radioEl) return;
            container.querySelectorAll('.bottle-type-option').forEach(opt => {
                opt.classList.toggle('is-selected', opt.dataset.bottleOption === radioEl.value);
            });
        }

        // Quantity & Dynamic Price Calculation
        function updateQty(delta) {
            const input = document.getElementById('qtyInput');
            if (!input) return;
            let val = parseInt(input.value) + delta;
            const max = parseInt(input.max) || 999;
            val = Math.max(1, Math.min(val, max));
            input.value = val;

            // Recalculate price
            const calc = document.getElementById('totalPriceCalc');
            const total = val * unitPrice;
            if (calc) {
                calc.textContent = '৳' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
            const stickyPrice = document.getElementById('stickyMobilePrice');
            if (stickyPrice) {
                stickyPrice.textContent = '৳' + Math.round(total).toLocaleString('en-US');
            }
        }

        // Tab Switcher
        function switchCyberTab(tabName, btn) {
            document.querySelectorAll('.cyber-tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.cyber-tab-content').forEach(c => c.classList.remove('active'));

            if (btn) btn.classList.add('active');
            const target = document.getElementById('tab-' + tabName);
            if (target) target.classList.add('active');
        }

        function jumpToProductTab(tabName) {
            const btn = document.getElementById('tabBtn-' + tabName);
            if (btn) {
                switchCyberTab(tabName, btn);
            }
            const station = document.getElementById('productTabsStation');
            if (station) {
                station.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        function triggerStickyOrderNow() {
            const form = document.getElementById('productAddToCartForm');
            if (!form) return;
            if (typeof form.requestSubmit === 'function') {
                form.requestSubmit();
            } else {
                form.submit();
            }
        }

        // Reveal sticky mobile order bar after scrolling past main purchase controls
        (function initMobileStickyOrderBar() {
            const bar = document.getElementById('mobileStickyOrderBar');
            const mainForm = document.getElementById('productAddToCartForm');
            if (!bar || !mainForm) return;

            function checkStickyVisibility() {
                const rect = mainForm.getBoundingClientRect();
                const show = rect.bottom < 20;
                bar.classList.toggle('visible', show);
                document.body.classList.toggle('has-product-sticky-bar', show);
            }

            window.addEventListener('scroll', checkStickyVisibility, { passive: true });
            window.addEventListener('resize', checkStickyVisibility, { passive: true });
            checkStickyVisibility();
        })();
    </script>

    <script>
        (function() {
            const vcPrice = {{ (float) ($product->sale_price ?? $product->price) }};
            // Record lightweight Behavioral ML taste signal (+1 view, +2 after 12s dwell)
            if (typeof window.nwkTrackTaste === 'function') {
                const productTastePayload = {
                    productId: {{ (int) $product->id }},
                    gender: @json(strtolower((string) ($product->gender ?? ''))),
                    family: @json((string) ($product->fragrance_family ?? '')),
                    notes: @json((string) ($product->scent_notes ?? '')),
                    size: @json(strtolower((string) ($product->bottle_size ?? ''))),
                    price: {{ (float) $product->display_price }},
                    weight: 1.5
                };
                window.nwkTrackTaste(productTastePayload);
                setTimeout(function() {
                    if (document.visibilityState === 'visible') {
                        window.nwkTrackTaste({ productId: {{ (int) $product->id }}, weight: 2 });
                    }
                }, 12000);
            }

            if (typeof fbq === 'function') {
                const viewOpts = '{{ $eventId ?? '' }}' ? { eventID: '{{ $eventId }}' } : {};
                fbq('track', 'ViewContent', {
                    content_name: @json($product->name),
                    content_category: @json($product->category?->name),
                    content_ids: ['{{ $product->id }}'],
                    contents: [{ id: '{{ $product->id }}', quantity: 1, item_price: vcPrice }],
                    content_type: 'product',
                    value: vcPrice,
                    currency: 'BDT'
                }, viewOpts);
            }
            if (typeof gtag === 'function') {
                gtag('event', 'view_item', {
                    currency: 'BDT',
                    value: vcPrice,
                    items: [{
                        item_id: '{{ $product->id }}',
                        item_name: @json($product->name),
                        item_brand: @json($settings['site_name'] ?? 'Nawarika'),
                        item_category: @json($product->category?->name ?? 'Perfume'),
                        price: vcPrice,
                        quantity: 1
                    }]
                });
            }
        })();
    </script>
@endpush