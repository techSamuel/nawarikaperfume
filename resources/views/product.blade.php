@extends('layouts.app')
@section('title', $product->name)
@if($product->description)
@section('meta_description', Str::limit($product->description, 160))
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

    $productSchema = array_filter([
        '@type' => 'Product',
        'name' => $product->name,
        'url' => route('product.show', $product->slug),
        'image' => $schemaImages,
        'description' => Str::limit(strip_tags((string) $product->description), 300),
        'sku' => (string) $product->id,
        'productID' => (string) $product->id,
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
                <a href="{{ route('home') }}">Home</a>
                <span class="separator">/</span>
                <a href="{{ route('shop') }}">Shop</a>
                @if($product->category)
                    <span class="separator">/</span>
                    <a href="{{ route('shop', ['category' => $product->category->slug]) }}">{{ $product->category->name }}</a>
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
                                    <img src="{{ $mediaList[0]['url'] }}" alt="{{ $product->name }}" id="mainMediaElement" fetchpriority="high" decoding="async">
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
                                        <img src="{{ $media['url'] }}" alt="Thumbnail {{ $index + 1 }}" loading="lazy" decoding="async">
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

                    {{-- PRICE DISPLAY PANEL --}}
                    <div class="cyber-price-panel">
                        <span class="cyber-price-current"
                            id="unitPriceDisplay">৳{{ number_format($product->display_price, 2) }}</span>
                        @if($product->isOnSale())
                            <span class="cyber-price-original">৳{{ number_format($product->price, 2) }}</span>
                            <span class="cyber-discount-pill">{{ $product->discount_percent }}% OFF</span>
                        @endif
                    </div>

                    {{-- DYNAMIC STOCK METER --}}
                    <div class="cyber-stock-meter {{ $product->isInStock() ? '' : 'out-of-stock' }}">
                        <div class="stock-meter-header">
                            <div class="stock-meter-status">
                                <span class="stock-dot"></span>
                                @if($product->isInStock())
                                    <span>In Stock & Ready to Ship</span>
                                @else
                                    <span>Currently Out of Stock</span>
                                @endif
                            </div>
                            <span style="font-weight: 700;">
                                {{ $product->isInStock() ? $product->stock . ' units left' : '0 available' }}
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
                    @if($product->isInStock())
                        <form action="{{ route('cart.add', $product->id) }}" method="POST" class="cyber-actions-group">
                            @csrf

                            <div class="cyber-qty-row">
                                <span class="cyber-qty-label">Quantity:</span>
                                <div class="cyber-qty-box">
                                    <button type="button" class="cyber-qty-btn" onclick="updateQty(-1)">−</button>
                                    <input type="number" name="quantity" id="qtyInput" value="1" min="1"
                                        max="{{ $product->stock }}" readonly class="cyber-qty-input">
                                    <button type="button" class="cyber-qty-btn" onclick="updateQty(1)">+</button>
                                </div>
                                <span style="margin-left: auto; font-size: 0.85rem; color: var(--text-muted);">
                                    Total: <strong id="totalPriceCalc"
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
                                    <span>Buy</span>
                                </button>
                                @php
                                    $isInWishlist = \App\Models\Wishlist::where('product_id', $product->id)
                                        ->where(auth()->check() ? ['user_id' => auth()->id()] : ['session_id' => session()->getId()])
                                        ->exists();
                                @endphp
                                <button type="button" class="btn-cyber-wishlist {{ $isInWishlist ? 'in-wishlist' : '' }}"
                                    onclick="toggleWishlist({{ $product->id }}, this)"
                                    title="{{ $isInWishlist ? 'Remove from Wishlist' : 'Add to Wishlist' }}"
                                    style="padding: 0 16px; border: 1px solid var(--border-color); background: var(--bg-card); border-radius: var(--radius-md); display: flex; align-items: center; justify-content: center; color: {{ $isInWishlist ? '#ef4444' : 'var(--text-primary)' }}; cursor: pointer; transition: all 0.2s ease; min-width: 56px;">
                                    <svg viewBox="0 0 24 24" width="24" height="24" stroke="currentColor" stroke-width="2"
                                        fill="{{ $isInWishlist ? 'currentColor' : 'none' }}">
                                        <path
                                            d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z">
                                        </path>
                                    </svg>
                                </button>
                            </div>
                        </form>
                    @else
                        <div style="margin-bottom: 24px; display: flex; gap: 12px;">
                            <button type="button" class="btn btn-outline btn-lg" disabled
                                style="flex: 1; opacity: 0.6; cursor: not-allowed;">
                                Currently Out of Stock
                            </button>
                            @php
                                $isInWishlist = \App\Models\Wishlist::where('product_id', $product->id)
                                    ->where(auth()->check() ? ['user_id' => auth()->id()] : ['session_id' => session()->getId()])
                                    ->exists();
                            @endphp
                            <button type="button" class="btn-cyber-wishlist {{ $isInWishlist ? 'in-wishlist' : '' }}"
                                onclick="toggleWishlist({{ $product->id }}, this)" title="Add to Wishlist"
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

                    @if(($settings['custom_combo_enabled'] ?? '1') === '1')
                        <div class="product-custom-combo-cta-wrap">
                            <a href="{{ route('custom-combo.index') }}" class="btn-custom-combo-cta">
                                <span class="combo-cta-icon">🧪</span>
                                <span class="combo-cta-text">
                                    <strong>{{ !empty($settings['custom_combo_section_title']) ? $settings['custom_combo_section_title'] : 'Customise Perfume Combo' }}</strong>
                                    <small>Pick 6ml, 15ml or 30ml bottles with your favourite scents</small>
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
                            <span>Cash on Delivery</span>
                        </div>
                        <div class="cyber-trust-card">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path>
                            </svg>
                            <span>Express Delivery</span>
                        </div>
                        <div class="cyber-trust-card">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                            </svg>
                            <span>100% Authentic</span>
                        </div>
                    </div>

                </div>
            </div>

            {{-- 2.5 INCLUDED SINGLE PERFUMES LIST (FOR COMBO PRODUCTS) --}}
            @if($includedPerfumes->count() > 0)
                <div class="combo-included-section">
                    <div class="combo-included-header">
                        <h3>🧴 Included Perfumes in This Combo ({{ $includedPerfumes->sum(fn($i) => max(1, (int) ($i->pivot->quantity ?? 1))) }} pcs)</h3>
                        <p>Click any perfume below to view its full details, scent notes, and single bottle price.</p>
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
                                        <span class="combo-included-link">View →</span>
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
            <div class="cyber-tabs-station">
                <div class="cyber-tabs-nav">
                    <button type="button" class="cyber-tab-btn active" onclick="switchCyberTab('desc', this)">
                        Description
                    </button>
                    <button type="button" class="cyber-tab-btn" onclick="switchCyberTab('screenshots', this)">
                        Screenshot Reviews ({{ $screenshotReviews->count() }})
                    </button>
                    <button type="button" class="cyber-tab-btn" onclick="switchCyberTab('reviews', this)">
                        Reviews ({{ $product->reviews ? $product->reviews->count() : 0 }})
                    </button>
                    <button type="button" class="cyber-tab-btn" onclick="switchCyberTab('specs', this)">
                        Specifications
                    </button>
                </div>

                {{-- TAB 1: DESCRIPTION --}}
                <div class="cyber-tab-content active" id="tab-desc">
                    @if($product->translated_description)
                        <div class="product-description-content">
                            {!! nl2br(e($product->translated_description)) !!}
                        </div>
                    @else
                        <div style="padding: 40px 0; text-align: center; color: var(--text-muted);">
                            No description provided for this product yet.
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
                        <div style="padding: 40px 0; text-align: center;">
                            <div style="font-size: 3rem; margin-bottom: 12px;">⭐</div>
                            <h3 style="margin-bottom: 6px; font-weight: 700;">No reviews yet</h3>
                            <p style="color: var(--text-muted);">Be the first to share feedback on this item!</p>
                        </div>
                    @endif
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
                            <h3 style="margin-bottom: 6px; font-weight: 700;">No screenshot reviews yet</h3>
                            <p style="color: var(--text-muted);">Customer chat and social review screenshots will appear here.
                            </p>
                        </div>
                    @endif
                </div>

                {{-- TAB 3: SPECIFICATIONS --}}
                <div class="cyber-tab-content" id="tab-specs">
                    <div class="cyber-spec-matrix">
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Product Name</span>
                            <span class="cyber-spec-val">{{ $product->name }}</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Category</span>
                            <span class="cyber-spec-val">{{ $product->category->name ?? 'General' }}</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Stock Status</span>
                            <span class="cyber-spec-val"
                                style="color: {{ $product->isInStock() ? 'var(--success)' : 'var(--danger)' }};">
                                {{ $product->isInStock() ? 'In Stock (' . $product->stock . ' Units)' : 'Out of Stock' }}
                            </span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Payment Options</span>
                            <span class="cyber-spec-val" style="color: var(--success);">Cash on Delivery</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Shipping Warranty</span>
                            <span class="cyber-spec-val">Free shipping on orders over ৳500</span>
                        </div>
                        <div class="cyber-spec-card">
                            <span class="cyber-spec-label">Product ID</span>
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
                    <span>Cash on Delivery</span>
                </div>
                <div class="cyber-trust-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"></path>
                    </svg>
                    <span>Express Delivery</span>
                </div>
                <div class="cyber-trust-card">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                    </svg>
                    <span>100% Authentic</span>
                </div>
            </div>

            {{-- 4. RELATED PRODUCTS CYBER SECTION --}}
            @if(isset($relatedProducts) && $relatedProducts->count() > 0)
                <section style="margin-top: 60px;">
                    <div style="display: flex; align-items: center; justify-content: space-between; margin-bottom: 24px;">
                        <h2 style="font-size: 1.5rem; font-weight: 800; color: var(--text-primary); letter-spacing: -0.5px;">
                            Recommended Products
                        </h2>
                        <a href="{{ route('shop') }}"
                            style="font-size: 0.85rem; font-weight: 700; color: var(--accent-primary); text-decoration: none;">
                            View All →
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
                                </a>
                                <div class="product-card-body">
                                    <h3 class="product-card-title">
                                        <a href="{{ route('product.show', $related->slug) }}">{{ $related->name }}</a>
                                    </h3>
                                    <div class="product-card-price" style="margin-bottom: 0;">
                                        <span class="price-current">৳{{ number_format($related->display_price, 2) }}</span>
                                        @if($related->isOnSale())
                                            <span class="price-original">৳{{ number_format($related->price, 2) }}</span>
                                        @endif
                                    </div>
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
            if (calc) {
                const total = val * unitPrice;
                calc.textContent = '৳' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            }
        }

        // Tab Switcher
        function switchCyberTab(tabName, btn) {
            document.querySelectorAll('.cyber-tab-btn').forEach(b => b.classList.remove('active'));
            document.querySelectorAll('.cyber-tab-content').forEach(c => c.classList.remove('active'));

            btn.classList.add('active');
            const target = document.getElementById('tab-' + tabName);
            if (target) target.classList.add('active');
        }
    </script>

    <script>
        if (typeof fbq === 'function') {
            const viewOpts = '{{ $eventId ?? '' }}' ? { eventID: '{{ $eventId }}' } : {};
            const vcPrice = {{ (float) ($product->sale_price ?? $product->price) }};
            fbq('track', 'ViewContent', {
                content_name: {{ json_encode($product->name) }},
                content_category: {{ json_encode($product->category?->name) }},
                content_ids: ['{{ $product->id }}'],
                contents: [{ id: '{{ $product->id }}', quantity: 1, item_price: vcPrice }],
                content_type: 'product',
                value: vcPrice,
                currency: 'BDT'
            }, viewOpts);
        }
    </script>
@endpush