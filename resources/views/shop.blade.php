@extends('layouts.app')
@php
    $activeCatObj = request('category') ? $categories->firstWhere('slug', request('category')) : null;
    $activeGender = request('gender');
    $activeSize = request('size');
    $activeFamilies = is_array(request('family')) ? request('family') : (request()->filled('family') ? [request('family')] : []);
    $activeNotes = is_array(request('note')) ? request('note') : (request()->filled('note') ? [request('note')] : []);
    $activeOccasions = is_array(request('occasion')) ? request('occasion') : (request()->filled('occasion') ? [request('occasion')] : []);
    $activeOnSale = request()->boolean('on_sale');
    $activeMinPrice = request('min_price');
    $activeMaxPrice = request('max_price');

    $filterOptions = $filterOptions ?? [
        'genders' => \App\Services\ProductFilterMetadataService::GENDERS,
        'families' => \App\Services\ProductFilterMetadataService::FRAGRANCE_FAMILIES,
        'notes' => \App\Services\ProductFilterMetadataService::POPULAR_NOTES,
        'occasions' => \App\Services\ProductFilterMetadataService::OCCASIONS,
        'sizes' => \App\Services\ProductFilterMetadataService::BOTTLE_SIZES,
    ];

    $hasAnyFilter = request()->filled('category')
        || request()->filled('search')
        || request()->filled('gender')
        || request()->filled('size')
        || !empty($activeFamilies)
        || !empty($activeNotes)
        || !empty($activeOccasions)
        || $activeOnSale
        || request()->filled('min_price')
        || request()->filled('max_price');

    $shopTitle = $activeCatObj
        ? ($activeCatObj->translated_name . ' Perfumes & Products')
        : (request('search') ? ('Search Results for "' . request('search') . '"') : 'Shop All Perfumes');
    $shopDesc = $activeCatObj
        ? ('Browse ' . $activeCatObj->translated_name . ' collection at ' . ($settings['site_name'] ?? 'Nawarika') . '. Cash on delivery available across Bangladesh.')
        : 'Browse our complete collection of premium inspired perfumes and combos. Filter by gender, perfume notes, scent family, bottle size (5ml, 6ml, 15ml, 30ml), occasion, and price.';
    $canonicalParams = [];
    if (request()->filled('category')) {
        $canonicalParams['category'] = request('category');
    }
    if ((int) request('page', 1) > 1) {
        $canonicalParams['page'] = (int) request('page');
    }
    $shopCanonical = route('shop', $canonicalParams);
@endphp
@section('title', $shopTitle)
@section('meta_description', $shopDesc)
@section('canonical', $shopCanonical)
@if(request()->filled('search'))
@section('meta_robots', 'noindex, follow')
@endif

@push('meta')
    @if($products->previousPageUrl())
        <link rel="prev" href="{{ $products->previousPageUrl() }}">
    @endif
    @if($products->nextPageUrl())
        <link rel="next" href="{{ $products->nextPageUrl() }}">
    @endif
@endpush

@section('content')
<style>
    .shop-filter-form { display: flex; flex-direction: column; gap: 16px; }
    .shop-filter-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .shop-chip-label { display: inline-flex; align-items: center; gap: 5px; padding: 5px 10px; border-radius: 999px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-secondary); font-size: 0.78rem; font-weight: 600; cursor: pointer; transition: all 0.18s ease; user-select: none; }
    .shop-chip-label:hover { border-color: var(--accent-primary); color: var(--text-primary); }
    .shop-chip-label input { display: none; }
    .shop-chip-label.is-active { background: var(--accent-primary); border-color: var(--accent-primary); color: #fff; }
    .shop-active-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin-bottom: 16px; }
    .shop-active-tag { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.4); color: var(--accent-primary); font-size: 0.76rem; font-weight: 700; }
    .shop-active-tag button { background: none; border: none; color: inherit; cursor: pointer; font-weight: 800; padding: 0 2px; line-height: 1; }
    .shop-price-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .shop-price-row input { width: 100%; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-primary); font-size: 0.82rem; }
    .shop-price-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .shop-preset-btn { padding: 4px 8px; border-radius: 6px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-secondary); font-size: 0.72rem; cursor: pointer; font-weight: 600; }
    .shop-preset-btn:hover { border-color: var(--accent-primary); color: var(--text-primary); }
    .shop-card-meta-row { display: flex; flex-wrap: wrap; gap: 5px; margin-bottom: 8px; }
    .shop-card-pill { font-size: 0.66rem; font-weight: 700; padding: 2px 7px; border-radius: 999px; background: var(--bg-secondary); border: 1px solid var(--border-color); color: var(--text-secondary); }
    .shop-card-notes { font-size: 0.74rem; color: var(--text-muted); margin: 0 0 10px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
    .shop-mobile-filter-toggle { display: none; width: 100%; margin-bottom: 14px; justify-content: space-between; align-items: center; padding: 12px 14px; border-radius: 10px; border: 1px solid var(--border-color); background: var(--bg-card); color: var(--text-primary); font-weight: 700; font-size: 0.9rem; cursor: pointer; }
    #shopResultsRoot.is-loading { opacity: 0.55; pointer-events: none; transition: opacity 0.15s ease; }
    @media (max-width: 1024px) {
        .shop-mobile-filter-toggle { display: flex; }
        .shop-sidebar-collapsible { display: none; margin-bottom: 16px; }
        .shop-sidebar-collapsible.is-open { display: flex; }
    }
</style>

<div class="container">
    <div class="shop-layout">
        {{-- SIDEBAR --}}
        <aside class="shop-sidebar">
            <button type="button" class="shop-mobile-filter-toggle" id="shopMobileFilterBtn" aria-expanded="false" onclick="const f=document.getElementById('shopFilterForm'); const open=f.classList.toggle('is-open'); this.setAttribute('aria-expanded', open ? 'true' : 'false'); const a=this.querySelector('.filter-toggle-arrow'); if(a) a.textContent=open ? '▲' : '▼';">
                <span>🎛️ Filters (Gender, Notes, Size, Price) @if($hasAnyFilter)<span class="pill-badge pill-combo" style="margin-left:6px; font-size:0.68rem; padding:2px 7px;">Active</span>@endif</span>
                <span class="filter-toggle-arrow">▼</span>
            </button>

            <form action="{{ route('shop') }}" method="GET" id="shopFilterForm" class="shop-filter-form shop-sidebar-collapsible">
                <input type="hidden" name="category" id="shopCategoryInput" value="{{ request('category') }}">
                <input type="hidden" name="sort" id="shopSortHidden" value="{{ request('sort', 'latest') }}">

                {{-- LIVE TYPE-AND-SEARCH --}}
                <div class="filter-card">
                    <h3>Search</h3>
                    <div class="search-bar" style="max-width:100%;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.35-4.35"></path></svg>
                        <input type="text" name="search" id="shopLiveSearchInput" value="{{ request('search') }}" placeholder="Type perfume, note (e.g. vanilla, rose)..." autocomplete="off">
                    </div>
                </div>

                {{-- GENDER FILTER --}}
                <div class="filter-card">
                    <h3>Gender</h3>
                    <div class="shop-filter-chips">
                        <label class="shop-chip-label {{ !$activeGender ? 'is-active' : '' }}">
                            <input type="radio" name="gender" value="" {{ !$activeGender ? 'checked' : '' }}> All
                        </label>
                        @foreach($filterOptions['genders'] as $gKey => $gLabel)
                            <label class="shop-chip-label {{ $activeGender === $gKey ? 'is-active' : '' }}">
                                <input type="radio" name="gender" value="{{ $gKey }}" {{ $activeGender === $gKey ? 'checked' : '' }}>
                                {{ $gKey === 'male' ? '♂' : ($gKey === 'female' ? '♀' : '⚧') }} {{ $gLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- BOTTLE SIZE / ML FILTER --}}
                <div class="filter-card">
                    <h3>Bottle Size / Type</h3>
                    <div class="shop-filter-chips">
                        <label class="shop-chip-label {{ !$activeSize ? 'is-active' : '' }}">
                            <input type="radio" name="size" value="" {{ !$activeSize ? 'checked' : '' }}> All
                        </label>
                        @foreach($filterOptions['sizes'] as $sKey => $sLabel)
                            <label class="shop-chip-label {{ strtolower((string) $activeSize) === $sKey ? 'is-active' : '' }}">
                                <input type="radio" name="size" value="{{ $sKey }}" {{ strtolower((string) $activeSize) === $sKey ? 'checked' : '' }}>
                                {{ $sLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- SCENT FAMILY FILTER --}}
                <div class="filter-card">
                    <h3>Fragrance Family</h3>
                    <div class="shop-filter-chips">
                        @foreach($filterOptions['families'] as $fam)
                            <label class="shop-chip-label {{ in_array($fam, $activeFamilies, true) ? 'is-active' : '' }}">
                                <input type="checkbox" name="family[]" value="{{ $fam }}" {{ in_array($fam, $activeFamilies, true) ? 'checked' : '' }}>
                                {{ $fam }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- PERFUME NOTES FILTER --}}
                <div class="filter-card">
                    <h3>Perfume Notes</h3>
                    <div class="shop-filter-chips" style="max-height: 175px; overflow-y: auto; padding-right: 4px;">
                        @foreach($filterOptions['notes'] as $note)
                            <label class="shop-chip-label {{ in_array($note, $activeNotes, true) ? 'is-active' : '' }}">
                                <input type="checkbox" name="note[]" value="{{ $note }}" {{ in_array($note, $activeNotes, true) ? 'checked' : '' }}>
                                🌿 {{ $note }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- OCCASION / SEASON FILTER --}}
                <div class="filter-card">
                    <h3>Occasion &amp; Season</h3>
                    <div class="shop-filter-chips">
                        @foreach($filterOptions['occasions'] as $occ)
                            <label class="shop-chip-label {{ in_array($occ, $activeOccasions, true) ? 'is-active' : '' }}">
                                <input type="checkbox" name="occasion[]" value="{{ $occ }}" {{ in_array($occ, $activeOccasions, true) ? 'checked' : '' }}>
                                {{ $occ }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- PRICE RANGE & DEALS --}}
                <div class="filter-card">
                    <h3>Price Range (৳)</h3>
                    <div class="shop-price-row">
                        <input type="number" name="min_price" id="shopMinPrice" value="{{ $activeMinPrice }}" min="0" placeholder="Min ৳">
                        <input type="number" name="max_price" id="shopMaxPrice" value="{{ $activeMaxPrice }}" min="0" placeholder="Max ৳">
                    </div>
                    <div class="shop-price-presets">
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset('', 250)">Under ৳250</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(250, 500)">৳250–৳500</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(500, 1000)">৳500–৳1000</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(1000, '')">৳1000+</button>
                    </div>
                    <label style="display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: 0.82rem; font-weight: 600; cursor: pointer; color: var(--text-primary);">
                        <input type="checkbox" name="on_sale" value="1" {{ $activeOnSale ? 'checked' : '' }} style="accent-color: var(--accent-primary); width: 16px; height: 16px;">
                        🔥 On Sale / Discounted Only
                    </label>
                </div>

                {{-- CATEGORIES --}}
                <div class="filter-card">
                    <h3>Categories</h3>
                    <ul class="filter-list">
                        <li>
                            <a href="{{ route('shop') }}" data-cat-slug="" class="shop-cat-link {{ !request('category') ? 'active' : '' }}">{{ __('messages.all_categories') }}</a>
                        </li>
                        @foreach($categories as $category)
                            <li>
                                <a href="{{ route('shop', ['category' => $category->slug]) }}" data-cat-slug="{{ $category->slug }}" class="shop-cat-link {{ request('category') === $category->slug ? 'active' : '' }}">
                                    {{ $category->translated_name }}
                                    <span class="filter-count">{{ $category->products_count }}</span>
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>

                <a href="{{ route('shop') }}" class="btn btn-outline btn-block" style="text-align: center;">✕ Reset All Filters</a>
            </form>
        </aside>

        {{-- PRODUCTS --}}
        <div id="shopResultsRoot">
            <div class="shop-header">
                <div>
                    <h1 style="margin-bottom: 4px;">
                        @if(request('category'))
                            {{ $categories->firstWhere('slug', request('category'))->translated_name ?? __('messages.shop') }}
                        @elseif(request('search'))
                            Results for "{{ request('search') }}"
                        @else
                            {{ __('messages.shop') }}
                        @endif
                    </h1>
                    <div style="font-size: 0.84rem; color: var(--text-muted);">
                        Showing {{ $products->total() }} {{ \Illuminate\Support\Str::plural('product', $products->total()) }}
                    </div>
                </div>
                <div class="shop-sort">
                    <select id="shopSortSelect" aria-label="Sort products">
                        <option value="latest" {{ request('sort', 'latest') === 'latest' ? 'selected' : '' }}>Recommended</option>
                        <option value="newest" {{ request('sort') === 'newest' ? 'selected' : '' }}>Newest First</option>
                        <option value="price_low" {{ request('sort') === 'price_low' ? 'selected' : '' }}>Price: Low to High</option>
                        <option value="price_high" {{ request('sort') === 'price_high' ? 'selected' : '' }}>Price: High to Low</option>
                        <option value="discount" {{ request('sort') === 'discount' ? 'selected' : '' }}>Biggest Discount</option>
                        <option value="name" {{ request('sort') === 'name' ? 'selected' : '' }}>Name: A-Z</option>
                    </select>
                </div>
            </div>

            @if($hasAnyFilter)
                <div class="shop-active-bar">
                    @if($activeCatObj)
                        <span class="shop-active-tag">Category: {{ $activeCatObj->translated_name }}</span>
                    @endif
                    @if($activeGender)
                        <span class="shop-active-tag">Gender: {{ ucfirst($activeGender) }}</span>
                    @endif
                    @if($activeSize)
                        <span class="shop-active-tag">Size: {{ strtoupper($activeSize) }}</span>
                    @endif
                    @foreach($activeFamilies as $af)
                        <span class="shop-active-tag">Family: {{ $af }}</span>
                    @endforeach
                    @foreach($activeNotes as $an)
                        <span class="shop-active-tag">Note: {{ $an }}</span>
                    @endforeach
                    @foreach($activeOccasions as $ao)
                        <span class="shop-active-tag">Occasion: {{ $ao }}</span>
                    @endforeach
                    @if($activeOnSale)
                        <span class="shop-active-tag">🔥 On Sale</span>
                    @endif
                    @if($activeMinPrice || $activeMaxPrice)
                        <span class="shop-active-tag">Price: ৳{{ $activeMinPrice ?: '0' }} – ৳{{ $activeMaxPrice ?: '∞' }}</span>
                    @endif
                    <a href="{{ route('shop') }}" style="font-size: 0.78rem; color: #f87171; font-weight: 700; text-decoration: underline;">Clear All</a>
                </div>
            @endif

            @if($products->count() > 0)
                <div class="product-grid">
                    @foreach($products as $product)
                        <div class="product-card animate-fade-in-up">
                            <a href="{{ route('product.show', $product->slug) }}" class="product-card-image" onmouseenter="let v=this.querySelector('video'); if(v) v.play()" onmouseleave="let v=this.querySelector('video'); if(v) { v.pause(); v.currentTime = 0; }">
                                @if(is_array($product->videos) && count($product->videos) > 0)
                                    <video src="{{ asset('uploads/' . $product->videos[0]) }}" muted loop playsinline preload="none" class="hover-video"></video>
                                @endif
                                @if($product->image)
                                    <img src="{{ asset('uploads/' . $product->image) }}" alt="{{ $product->translated_name }}" @if($loop->index >= 4) loading="lazy" @endif decoding="async">
                                @else
                                    <div class="img-placeholder">🛍️</div>
                                @endif
                                @if($product->isOnSale())
                                    <span class="product-card-badge badge-sale">-{{ $product->discount_percent }}%</span>
                                @elseif($product->created_at->diffInDays(now()) < 7)
                                    <span class="product-card-badge badge-new">New</span>
                                @endif
                                @if(!$product->isInStock())
                                    <span class="product-card-badge badge-out">Sold Out</span>
                                @endif
                            </a>
                            <div class="product-card-body product-card-body-pad">
                                @if($product->gender_label || $product->ml_label)
                                    <div class="shop-card-meta-row">
                                        @if($product->gender_label)
                                            <span class="pill-badge {{ $product->gender === 'male' ? 'pill-male' : ($product->gender === 'female' ? 'pill-female' : 'pill-unisex') }}" style="font-size:0.66rem; padding:2px 7px;">{{ $product->gender === 'male' ? '♂' : ($product->gender === 'female' ? '♀' : '⚧') }} {{ $product->gender_label }}</span>
                                        @endif
                                        @if($product->ml_label)
                                            <span class="pill-badge pill-size" style="font-size:0.66rem; padding:2px 7px;">🧴 {{ $product->ml_label }}</span>
                                        @endif
                                    </div>
                                @endif
                                <h3 class="product-card-title" style="margin-bottom: 6px; font-size: 1.02rem; font-weight: 600; letter-spacing: -0.2px;">
                                    <a href="{{ route('product.show', $product->slug) }}">{{ $product->translated_name }}</a>
                                </h3>
                                @if($product->scent_notes)
                                    <p class="shop-card-notes" title="{{ $product->scent_notes }}">🌿 {{ $product->scent_notes }}</p>
                                @endif
                                <div class="product-card-price" style="margin-bottom: 14px; display: flex; gap: 6px; align-items: center;">
                                    <span class="price-current" style="font-weight: 800; font-size: 1.1rem; color: var(--accent-primary);">৳{{ number_format($product->display_price, 2) }}</span>
                                    @if($product->isOnSale())
                                        <span class="price-original" style="text-decoration: line-through; color: var(--text-muted); font-size: 0.84rem;">৳{{ number_format($product->price, 2) }}</span>
                                    @endif
                                </div>
                                <div class="product-card-actions" style="margin-top: auto; display: flex; gap: 6px;">
                                    <form action="{{ route('cart.add', $product->id) }}" method="POST" style="flex: 1; min-width: 0;">
                                        @csrf
                                        <input type="hidden" name="quantity" value="1">
                                        <button type="submit" class="btn btn-primary btn-block product-card-cta-btn" {{ !$product->isInStock() ? 'disabled' : '' }}>
                                            {{ $product->isInStock() ? __('messages.buy') : __('messages.out_of_stock') }}
                                        </button>
                                    </form>
                                    <button type="button" onclick="toggleWishlist({{ $product->id }}, this)" class="btn btn-outline product-card-wish-btn" title="Wishlist" aria-label="Add to Wishlist">
                                        <svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                    </button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="pagination-wrapper">
                    {{ $products->links() }}
                </div>
            @else
                <div class="empty-state">
                    <div class="empty-icon">🔍</div>
                    <h3>No products found</h3>
                    <p>Try adjusting your gender, perfume note, size, or price filters</p>
                    <a href="{{ route('shop') }}" class="btn btn-outline">Clear Filters</a>
                </div>
            @endif
        </div>
    </div>
</div>
@endsection

@push('scripts')
@php
    $shopBreadcrumbs = [
        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home', 'item' => route('home')],
        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Shop', 'item' => route('shop')],
    ];
    if ($activeCatObj) {
        $shopBreadcrumbs[] = [
            '@type' => 'ListItem', 'position' => 3,
            'name' => $activeCatObj->name,
            'item' => route('shop', ['category' => $activeCatObj->slug]),
        ];
    }
    $itemListElements = [];
    foreach ($products as $idx => $p) {
        $itemListElements[] = [
            '@type' => 'ListItem',
            'position' => $idx + 1,
            'url' => route('product.show', $p->slug),
            'name' => $p->name,
        ];
    }
    $shopSchema = [
        '@context' => 'https://schema.org',
        '@graph' => [
            [
                '@type' => 'CollectionPage',
                'name' => $shopTitle,
                'description' => $shopDesc,
                'url' => $shopCanonical,
                'mainEntity' => [
                    '@type' => 'ItemList',
                    'numberOfItems' => count($itemListElements),
                    'itemListElement' => $itemListElements,
                ],
            ],
            [
                '@type' => 'BreadcrumbList',
                'itemListElement' => $shopBreadcrumbs,
            ],
        ],
    ];
@endphp
<script type="application/ld+json">{!! json_encode($shopSchema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) !!}</script>
<script>
    (function () {
        const form = document.getElementById('shopFilterForm');
        const resultsRoot = document.getElementById('shopResultsRoot');
        const searchInput = document.getElementById('shopLiveSearchInput');
        const minInput = document.getElementById('shopMinPrice');
        const maxInput = document.getElementById('shopMaxPrice');
        const catInput = document.getElementById('shopCategoryInput');
        const sortHidden = document.getElementById('shopSortHidden');
        if (!form || !resultsRoot) return;

        let debounceTimer = null;
        let activeController = null;

        function syncChipClasses() {
            form.querySelectorAll('.shop-chip-label').forEach(lbl => {
                const inp = lbl.querySelector('input');
                if (inp) lbl.classList.toggle('is-active', !!inp.checked);
            });
        }

        function buildQueryUrl(pageUrl) {
            if (pageUrl) return pageUrl;
            const params = new URLSearchParams();
            const fd = new FormData(form);
            for (const [k, v] of fd.entries()) {
                if (String(v).trim() !== '') {
                    params.append(k, v);
                }
            }
            const qs = params.toString();
            return form.action + (qs ? '?' + qs : '');
        }

        function fetchShopResults(customUrl) {
            const url = buildQueryUrl(customUrl);
            const fetchUrl = url + (url.includes('?') ? '&live=1' : '?live=1');

            if (activeController) {
                try { activeController.abort(); } catch (e) {}
            }
            activeController = new AbortController();
            resultsRoot.classList.add('is-loading');

            fetch(fetchUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                signal: activeController.signal
            })
            .then(r => r.text())
            .then(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextRoot = doc.getElementById('shopResultsRoot');
                if (nextRoot) {
                    resultsRoot.innerHTML = nextRoot.innerHTML;
                    bindSortAndPagination();
                }
                window.history.replaceState({}, '', url);
            })
            .catch(err => {
                if (err.name !== 'AbortError') {
                    console.error('Shop live filter failed:', err);
                }
            })
            .finally(() => {
                resultsRoot.classList.remove('is-loading');
            });
        }

        function scheduleFetch(delayMs) {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(() => fetchShopResults(), delayMs);
        }

        function bindSortAndPagination() {
            const sortSelect = document.getElementById('shopSortSelect');
            if (sortSelect) {
                sortSelect.addEventListener('change', function () {
                    if (sortHidden) sortHidden.value = this.value;
                    fetchShopResults();
                });
            }
            resultsRoot.querySelectorAll('.pagination-wrapper a').forEach(link => {
                link.addEventListener('click', function (e) {
                    e.preventDefault();
                    fetchShopResults(this.href);
                    resultsRoot.scrollIntoView({ behavior: 'smooth', block: 'start' });
                });
            });
        }

        // Instant type-and-search (no Enter needed)
        if (searchInput) {
            searchInput.addEventListener('input', () => scheduleFetch(250));
            searchInput.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    fetchShopResults();
                }
            });
        }
        [minInput, maxInput].forEach(el => {
            if (el) el.addEventListener('input', () => scheduleFetch(350));
        });

        form.addEventListener('change', function (e) {
            if (e.target.matches('input[type="radio"], input[type="checkbox"]')) {
                syncChipClasses();
                scheduleFetch(80);
            }
        });

        form.querySelectorAll('.shop-cat-link').forEach(link => {
            link.addEventListener('click', function (e) {
                e.preventDefault();
                if (catInput) catInput.value = this.dataset.catSlug || '';
                form.querySelectorAll('.shop-cat-link').forEach(a => a.classList.remove('active'));
                this.classList.add('active');
                fetchShopResults();
            });
        });

        window.applyPricePreset = function (minVal, maxVal) {
            if (minInput) minInput.value = minVal;
            if (maxInput) maxInput.value = maxVal;
            fetchShopResults();
        };

        bindSortAndPagination();
    })();
</script>
@if(request()->filled('search'))
<script>
    if (typeof fbq === 'function') {
        const searchOpts = '{{ $searchEventId ?? '' }}' ? { eventID: '{{ $searchEventId }}' } : {};
        fbq('track', 'Search', {
            search_string: '{{ addslashes(request('search')) }}'
        }, searchOpts);
    }
</script>
@endif
@endpush
