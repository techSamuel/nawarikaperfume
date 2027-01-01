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
    $hasFacetOrNonCanonicalFilter = request()->filled('search')
        || request()->filled('gender')
        || request()->filled('size')
        || !empty($activeFamilies)
        || !empty($activeNotes)
        || !empty($activeOccasions)
        || $activeOnSale
        || request()->filled('min_price')
        || request()->filled('max_price')
        || (request()->filled('sort') && request('sort') !== 'latest')
        || request()->boolean('live')
        || $products->total() === 0;
@endphp
@section('title', $shopTitle)
@section('meta_description', $shopDesc)
@section('canonical', $shopCanonical)
@if($hasFacetOrNonCanonicalFilter)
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
@php
    $activeFilterCount = (request()->filled('category') ? 1 : 0)
        + (request()->filled('gender') ? 1 : 0)
        + (request()->filled('size') ? 1 : 0)
        + count($activeFamilies)
        + count($activeNotes)
        + count($activeOccasions)
        + ($activeOnSale ? 1 : 0)
        + (request()->filled('min_price') || request()->filled('max_price') ? 1 : 0);
@endphp
<style>
    .shop-filter-form { display: flex; flex-direction: column; gap: 16px; }
    .shop-filter-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .shop-chip-label { display: inline-flex; align-items: center; gap: 5px; padding: 6px 11px; border-radius: 999px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-secondary); font-size: 0.78rem; font-weight: 600; cursor: pointer; transition: all 0.18s ease; user-select: none; }
    .shop-chip-label:hover { border-color: var(--accent-primary); color: var(--text-primary); }
    .shop-chip-label input { display: none; }
    .shop-chip-label.is-active { background: var(--accent-primary); border-color: var(--accent-primary); color: #fff; }
    .shop-active-bar { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-bottom: 14px; }
    .shop-active-tag { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border-radius: 999px; background: rgba(16, 185, 129, 0.14); border: 1px solid rgba(16, 185, 129, 0.4); color: var(--accent-primary); font-size: 0.74rem; font-weight: 700; }
    .shop-price-row { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .shop-price-row input { width: 100%; padding: 8px 10px; border-radius: 8px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-primary); font-size: 0.85rem; }
    .shop-price-presets { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
    .shop-preset-btn { padding: 5px 9px; border-radius: 6px; border: 1px solid var(--border-color); background: var(--bg-secondary); color: var(--text-secondary); font-size: 0.74rem; cursor: pointer; font-weight: 600; }
    .shop-preset-btn:hover { border-color: var(--accent-primary); color: var(--text-primary); }
    .shop-card-meta-row { display: flex; flex-wrap: wrap; gap: 4px; margin-bottom: 6px; }
    .shop-card-notes { font-size: 0.73rem; color: var(--text-muted); margin: 0 0 10px; display: -webkit-box; -webkit-line-clamp: 1; -webkit-box-orient: vertical; overflow: hidden; }
    #shopResultsRoot { min-width: 0; width: 100%; }
    #shopResultsRoot.is-loading { opacity: 0.55; pointer-events: none; transition: opacity 0.15s ease; }

    /* Mobile / Tablet Native-Style Shop Toolbar & Slide-Over Filter Drawer */
    .shop-mobile-bar { display: none; }
    .shop-drawer-backdrop { display: none; }
    .shop-drawer-header, .shop-drawer-footer { display: none; }

    @media (max-width: 1024px) {
        .shop-mobile-bar {
            display: flex;
            flex-direction: column;
            gap: 10px;
            margin-bottom: 14px;
        }
        .shop-mobile-search-wrap {
            position: relative;
            width: 100%;
        }
        .shop-mobile-search-wrap svg {
            position: absolute;
            left: 13px;
            top: 50%;
            transform: translateY(-50%);
            width: 17px;
            height: 17px;
            color: var(--text-muted);
            pointer-events: none;
        }
        .shop-mobile-search-wrap input {
            width: 100%;
            padding: 11px 14px 11px 40px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            background: var(--bg-card);
            color: var(--text-primary);
            font-size: 16px;
            outline: none;
        }
        .shop-mobile-search-wrap input:focus {
            border-color: var(--accent-primary);
        }
        .shop-mobile-controls-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
        }
        .shop-mobile-filter-trigger {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 6px;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            background: var(--bg-card);
            color: var(--text-primary);
            font-weight: 700;
            font-size: 0.86rem;
            cursor: pointer;
            width: 100%;
        }
        .shop-mobile-sort-select {
            width: 100%;
            padding: 10px 12px;
            border-radius: 10px;
            border: 1px solid var(--border-color);
            background: var(--bg-card);
            color: var(--text-primary);
            font-weight: 600;
            font-size: 0.86rem;
            outline: none;
        }
        .shop-quick-strip {
            display: flex;
            gap: 6px;
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            padding: 2px 0 4px;
            scrollbar-width: none;
        }
        .shop-quick-strip::-webkit-scrollbar { display: none; }
        .shop-quick-pill {
            flex-shrink: 0;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            padding: 7px 12px;
            border-radius: 999px;
            border: 1px solid var(--border-color);
            background: var(--bg-card);
            color: var(--text-secondary);
            font-size: 0.78rem;
            font-weight: 700;
            cursor: pointer;
            white-space: nowrap;
            text-decoration: none;
        }
        .shop-quick-pill.is-active {
            background: var(--accent-primary);
            border-color: var(--accent-primary);
            color: #fff;
        }

        /* Hide duplicate desktop sort dropdown & search inside drawer on mobile */
        .shop-header .shop-sort { display: none; }
        .shop-header { margin-bottom: 12px; gap: 6px; }
        .shop-header h1 { font-size: 1.35rem; margin-bottom: 2px; }

        /* Off-canvas Slide-Over Filter Drawer */
        .shop-drawer-backdrop.is-open {
            display: block;
            position: fixed;
            inset: 0;
            background: rgba(0, 0, 0, 0.55);
            backdrop-filter: blur(3px);
            z-index: 10010;
        }
        .shop-sidebar-collapsible {
            position: fixed;
            top: 0;
            left: 0;
            bottom: 0;
            width: min(360px, 90vw);
            height: 100vh;
            height: 100dvh;
            background: var(--bg-primary);
            z-index: 10011;
            transform: translateX(-105%);
            transition: transform 0.28s cubic-bezier(0.4, 0, 0.2, 1);
            display: flex !important;
            flex-direction: column;
            gap: 0;
            box-shadow: 4px 0 28px rgba(0, 0, 0, 0.3);
        }
        .shop-sidebar-collapsible.is-open {
            transform: translateX(0);
        }
        .shop-drawer-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            padding: 14px 16px;
            border-bottom: 1px solid var(--border-color);
            background: var(--bg-secondary);
            flex-shrink: 0;
        }
        .shop-drawer-body {
            flex: 1;
            overflow-y: auto;
            -webkit-overflow-scrolling: touch;
            padding: 14px 14px 20px;
            display: flex;
            flex-direction: column;
            gap: 12px;
        }
        .shop-drawer-body .filter-card {
            padding: 14px;
            margin-bottom: 0;
        }
        .shop-drawer-body .filter-card h3 {
            margin-bottom: 10px;
            padding-bottom: 8px;
        }
        .shop-drawer-footer {
            display: grid;
            grid-template-columns: auto 1fr;
            gap: 10px;
            padding: 12px 14px calc(12px + env(safe-area-inset-bottom, 0px));
            border-top: 1px solid var(--border-color);
            background: var(--bg-secondary);
            flex-shrink: 0;
        }
        .shop-desktop-reset-link, .shop-desktop-search-card { display: none; }
    }
    @media (min-width: 1025px) {
        .shop-drawer-body {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
    }

    /* Mobile-only Load More & Auto-Load on Scroll (Desktop keeps classic pagination) */
    .shop-mobile-load-more {
        display: none;
    }
    @media (max-width: 768px) {
        .shop-desktop-pagination {
            display: none !important;
        }
        .shop-mobile-load-more {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px;
            margin-top: 22px;
            padding: 8px 0 16px;
        }
        .shop-load-more-status {
            font-size: 0.78rem;
            color: var(--text-muted);
            font-weight: 600;
        }
        .shop-load-more-btn {
            width: 100%;
            max-width: 320px;
            min-height: 44px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.88rem;
        }
        .shop-load-more-btn:disabled {
            opacity: 0.75;
            cursor: wait;
        }
        .load-more-spinner {
            width: 16px;
            height: 16px;
            border: 2px solid rgba(16, 185, 129, 0.25);
            border-top-color: var(--accent-primary);
            border-radius: 50%;
            animation: shopLoadSpin 0.7s linear infinite;
            flex-shrink: 0;
        }
        .shop-load-more-end {
            font-size: 0.78rem;
            color: var(--text-muted);
            padding: 6px 14px;
            border-radius: 999px;
            background: var(--bg-secondary);
            border: 1px solid var(--border-color);
        }
        .shop-infinite-sentinel {
            width: 100%;
            height: 1px;
        }
    }
    @keyframes shopLoadSpin {
        to { transform: rotate(360deg); }
    }
</style>

<div class="shop-drawer-backdrop" id="shopDrawerBackdrop" onclick="closeShopFilterDrawer()"></div>

<div class="container">
    <div class="shop-layout">
        {{-- SIDEBAR / MOBILE FILTER DRAWER --}}
        <aside class="shop-sidebar">
            {{-- MOBILE / TABLET ALWAYS-VISIBLE SEARCH + FILTER + SORT + QUICK CHIPS --}}
            <div class="shop-mobile-bar">
                <div class="shop-mobile-search-wrap">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.35-4.35"></path></svg>
                    <input type="search" id="shopMobileSearchInput" value="{{ request('search') }}" placeholder="{{ __('messages.shop_search_placeholder') }}" autocomplete="off">
                </div>

                <div class="shop-mobile-controls-row">
                    <button type="button" class="shop-mobile-filter-trigger" id="shopMobileFilterBtn" onclick="openShopFilterDrawer()">
                        <span>🎛️ {{ __('messages.filters') }}</span>
                        <span id="shopMobileFilterBadge" class="pill-badge pill-combo" style="font-size:0.68rem; padding:2px 7px; {{ $activeFilterCount > 0 ? '' : 'display:none;' }}">{{ $activeFilterCount }}</span>
                    </button>
                    <select id="shopMobileSortSelect" class="shop-mobile-sort-select" aria-label="Sort products">
                        <option value="latest" {{ request('sort', 'latest') === 'latest' ? 'selected' : '' }}>{{ __('messages.sort_prefix') }} {{ __('messages.sort_recommended') }}</option>
                        <option value="newest" {{ request('sort') === 'newest' ? 'selected' : '' }}>{{ __('messages.sort_prefix') }} {{ __('messages.sort_newest') }}</option>
                        <option value="price_low" {{ request('sort') === 'price_low' ? 'selected' : '' }}>{{ __('messages.sort_price_low') }}</option>
                        <option value="price_high" {{ request('sort') === 'price_high' ? 'selected' : '' }}>{{ __('messages.sort_price_high') }}</option>
                        <option value="discount" {{ request('sort') === 'discount' ? 'selected' : '' }}>{{ __('messages.sort_discount') }}</option>
                        <option value="name" {{ request('sort') === 'name' ? 'selected' : '' }}>{{ __('messages.sort_name') }}</option>
                    </select>
                </div>

                <div class="shop-quick-strip" aria-label="Quick filters">
                    <button type="button" class="shop-quick-pill {{ !$hasAnyFilter ? 'is-active' : '' }}" data-quick-reset="1" onclick="applyQuickShopFilter('reset', '')">{{ __('messages.all') }}</button>
                    <button type="button" class="shop-quick-pill {{ $activeGender === 'male' ? 'is-active' : '' }}" data-quick-type="gender" data-quick-val="male" onclick="applyQuickShopFilter('gender', 'male')">♂ {{ __('messages.male') }}</button>
                    <button type="button" class="shop-quick-pill {{ $activeGender === 'female' ? 'is-active' : '' }}" data-quick-type="gender" data-quick-val="female" onclick="applyQuickShopFilter('gender', 'female')">♀ {{ __('messages.female') }}</button>
                    <button type="button" class="shop-quick-pill {{ $activeGender === 'unisex' ? 'is-active' : '' }}" data-quick-type="gender" data-quick-val="unisex" onclick="applyQuickShopFilter('gender', 'unisex')">⚧ {{ __('messages.unisex') }}</button>
                    <button type="button" class="shop-quick-pill {{ strtolower((string) $activeSize) === 'combo' ? 'is-active' : '' }}" data-quick-type="size" data-quick-val="combo" onclick="applyQuickShopFilter('size', 'combo')">🎁 {{ __('messages.combo') }}</button>
                    <button type="button" class="shop-quick-pill {{ strtolower((string) $activeSize) === '5ml' ? 'is-active' : '' }}" data-quick-type="size" data-quick-val="5ml" onclick="applyQuickShopFilter('size', '5ml')">5ml</button>
                    <button type="button" class="shop-quick-pill {{ strtolower((string) $activeSize) === '6ml' ? 'is-active' : '' }}" data-quick-type="size" data-quick-val="6ml" onclick="applyQuickShopFilter('size', '6ml')">6ml</button>
                    <button type="button" class="shop-quick-pill {{ strtolower((string) $activeSize) === '15ml' ? 'is-active' : '' }}" data-quick-type="size" data-quick-val="15ml" onclick="applyQuickShopFilter('size', '15ml')">15ml</button>
                    <button type="button" class="shop-quick-pill {{ strtolower((string) $activeSize) === '30ml' ? 'is-active' : '' }}" data-quick-type="size" data-quick-val="30ml" onclick="applyQuickShopFilter('size', '30ml')">30ml</button>
                    <button type="button" class="shop-quick-pill {{ $activeOnSale ? 'is-active' : '' }}" data-quick-type="on_sale" data-quick-val="1" onclick="applyQuickShopFilter('on_sale', '1')">🔥 {{ __('messages.on_sale') }}</button>
                </div>
            </div>

            <form action="{{ route('shop') }}" method="GET" id="shopFilterForm" class="shop-filter-form shop-sidebar-collapsible">
                <div class="shop-drawer-header">
                    <strong style="font-size: 1rem; color: var(--text-primary);">🎛️ {{ __('messages.filter_perfumes') }}</strong>
                    <button type="button" onclick="closeShopFilterDrawer()" aria-label="Close filters" style="background:none; border:none; color:var(--text-primary); font-size:1.6rem; line-height:1; cursor:pointer; padding:2px 6px;">&times;</button>
                </div>

                <div class="shop-drawer-body">
                <input type="hidden" name="category" id="shopCategoryInput" value="{{ request('category') }}">
                <input type="hidden" name="sort" id="shopSortHidden" value="{{ request('sort', 'latest') }}">

                {{-- LIVE TYPE-AND-SEARCH (DESKTOP SIDEBAR) --}}
                <div class="filter-card shop-desktop-search-card">
                    <h3>{{ __('messages.search') }}</h3>
                    <div class="search-bar" style="max-width:100%;">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="8"></circle><path d="m21 21-4.35-4.35"></path></svg>
                        <input type="text" name="search" id="shopLiveSearchInput" value="{{ request('search') }}" placeholder="{{ __('messages.shop_search_placeholder') }}" autocomplete="off">
                    </div>
                </div>

                {{-- GENDER FILTER --}}
                <div class="filter-card">
                    <h3>{{ __('messages.gender') }}</h3>
                    <div class="shop-filter-chips">
                        <label class="shop-chip-label {{ !$activeGender ? 'is-active' : '' }}">
                            <input type="radio" name="gender" value="" {{ !$activeGender ? 'checked' : '' }}> {{ __('messages.all') }}
                        </label>
                        @foreach($filterOptions['genders'] as $gKey => $gLabel)
                            <label class="shop-chip-label {{ $activeGender === $gKey ? 'is-active' : '' }}">
                                <input type="radio" name="gender" value="{{ $gKey }}" {{ $activeGender === $gKey ? 'checked' : '' }}>
                                {{ $gKey === 'male' ? '♂' : ($gKey === 'female' ? '♀' : '⚧') }} {{ __('messages.' . $gKey) }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- BOTTLE SIZE / ML FILTER --}}
                <div class="filter-card">
                    <h3>{{ __('messages.bottle_size_type') }}</h3>
                    <div class="shop-filter-chips">
                        <label class="shop-chip-label {{ !$activeSize ? 'is-active' : '' }}">
                            <input type="radio" name="size" value="" {{ !$activeSize ? 'checked' : '' }}> {{ __('messages.all') }}
                        </label>
                        @foreach($filterOptions['sizes'] as $sKey => $sLabel)
                            <label class="shop-chip-label {{ strtolower((string) $activeSize) === $sKey ? 'is-active' : '' }}">
                                <input type="radio" name="size" value="{{ $sKey }}" {{ strtolower((string) $activeSize) === $sKey ? 'checked' : '' }}>
                                {{ $sKey === 'combo' ? __('messages.combo') : $sLabel }}
                            </label>
                        @endforeach
                    </div>
                </div>

                {{-- SCENT FAMILY FILTER --}}
                <div class="filter-card">
                    <h3>{{ __('messages.fragrance_family') }}</h3>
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
                    <h3>{{ __('messages.perfume_notes') }}</h3>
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
                    <h3>{{ __('messages.occasion_season') }}</h3>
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
                    <h3>{{ __('messages.price_range') }}</h3>
                    <div class="shop-price-row">
                        <input type="number" name="min_price" id="shopMinPrice" value="{{ $activeMinPrice }}" min="0" placeholder="{{ __('messages.min_price') }}">
                        <input type="number" name="max_price" id="shopMaxPrice" value="{{ $activeMaxPrice }}" min="0" placeholder="{{ __('messages.max_price') }}">
                    </div>
                    <div class="shop-price-presets">
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset('', 250)">{{ __('messages.under_250') }}</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(250, 500)">৳250–৳500</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(500, 1000)">৳500–৳1000</button>
                        <button type="button" class="shop-preset-btn" onclick="applyPricePreset(1000, '')">৳1000+</button>
                    </div>
                    <label style="display: flex; align-items: center; gap: 8px; margin-top: 12px; font-size: 0.82rem; font-weight: 600; cursor: pointer; color: var(--text-primary);">
                        <input type="checkbox" name="on_sale" value="1" {{ $activeOnSale ? 'checked' : '' }} style="accent-color: var(--accent-primary); width: 16px; height: 16px;">
                        🔥 {{ __('messages.on_sale_only') }}
                    </label>
                </div>

                {{-- CATEGORIES --}}
                <div class="filter-card">
                    <h3>{{ __('messages.categories') }}</h3>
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

                <a href="{{ route('shop') }}" class="btn btn-outline btn-block shop-desktop-reset-link" style="text-align: center;">{{ __('messages.reset_all_filters') }}</a>
                </div>

                <div class="shop-drawer-footer">
                    <a href="{{ route('shop') }}" class="btn btn-outline" style="padding: 11px 14px; font-size: 0.85rem;">{{ __('messages.reset') }}</a>
                    <button type="button" class="btn btn-primary" onclick="closeShopFilterDrawer()" style="padding: 11px 16px; font-weight: 800; font-size: 0.9rem;">
                        {{ __('messages.apply_view_results') }}
                    </button>
                </div>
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
                            {{ __('messages.results_for') }} "{{ request('search') }}"
                        @else
                            {{ __('messages.shop') }}
                        @endif
                    </h1>
                    @php
                        $shopOffersList = $shopOffers ?? collect();
                        $shopOffersCount = (int) ($shopOffersTotal ?? $shopOffersList->count());
                        $combinedShopTotal = $products->total() + $shopOffersCount;
                    @endphp
                    <div style="font-size: 0.84rem; color: var(--text-muted);">
                        {{ __('messages.showing') }} {{ $combinedShopTotal }} {{ $combinedShopTotal === 1 ? __('messages.product_singular') : __('messages.product_plural') }}
                    </div>
                    @if($activeCatObj && !empty(trim((string) $activeCatObj->description)))
                        <p class="shop-category-seo-intro" style="margin: 8px 0 0; font-size: 0.88rem; color: var(--text-secondary); max-width: 680px; line-height: 1.55;">
                            {{ $activeCatObj->description }}
                        </p>
                    @endif
                </div>
                <div class="shop-sort">
                    <select id="shopSortSelect" aria-label="Sort products">
                        <option value="latest" {{ request('sort', 'latest') === 'latest' ? 'selected' : '' }}>{{ __('messages.sort_recommended') }}</option>
                        <option value="newest" {{ request('sort') === 'newest' ? 'selected' : '' }}>{{ __('messages.sort_newest') }}</option>
                        <option value="price_low" {{ request('sort') === 'price_low' ? 'selected' : '' }}>{{ __('messages.sort_price_low') }}</option>
                        <option value="price_high" {{ request('sort') === 'price_high' ? 'selected' : '' }}>{{ __('messages.sort_price_high') }}</option>
                        <option value="discount" {{ request('sort') === 'discount' ? 'selected' : '' }}>{{ __('messages.sort_discount') }}</option>
                        <option value="name" {{ request('sort') === 'name' ? 'selected' : '' }}>{{ __('messages.sort_name') }}</option>
                    </select>
                </div>
            </div>

            @if($hasAnyFilter)
                <div class="shop-active-bar">
                    @if($activeCatObj)
                        <span class="shop-active-tag">{{ __('messages.category_label') }}: {{ $activeCatObj->translated_name }}</span>
                    @endif
                    @if($activeGender)
                        <span class="shop-active-tag">{{ __('messages.gender') }}: {{ __('messages.' . strtolower($activeGender)) }}</span>
                    @endif
                    @if($activeSize)
                        <span class="shop-active-tag">{{ __('messages.size_label') }}: {{ strtoupper($activeSize) }}</span>
                    @endif
                    @foreach($activeFamilies as $af)
                        <span class="shop-active-tag">{{ __('messages.family_label') }}: {{ $af }}</span>
                    @endforeach
                    @foreach($activeNotes as $an)
                        <span class="shop-active-tag">{{ __('messages.note_label') }}: {{ $an }}</span>
                    @endforeach
                    @foreach($activeOccasions as $ao)
                        <span class="shop-active-tag">{{ __('messages.occasion_label') }}: {{ $ao }}</span>
                    @endforeach
                    @if($activeOnSale)
                        <span class="shop-active-tag">🔥 {{ __('messages.on_sale') }}</span>
                    @endif
                    @if($activeMinPrice || $activeMaxPrice)
                        <span class="shop-active-tag">{{ __('messages.price_label') }}: ৳{{ $activeMinPrice ?: '0' }} – ৳{{ $activeMaxPrice ?: '∞' }}</span>
                    @endif
                    <a href="{{ route('shop') }}" style="font-size: 0.78rem; color: #f87171; font-weight: 700; text-decoration: underline;">{{ __('messages.clear_all') }}</a>
                </div>
            @endif

            @if(!$hasAnyFilter && isset($personalizedProducts) && $personalizedProducts->count() > 0)
                @include('partials.ml_recommended_strip', ['personalizedProducts' => $personalizedProducts, 'compact' => true])
            @endif

            @php
                $shopCardsList = $shopCards ?? $shopOffersList->map(fn($o) => ['type' => 'offer', 'model' => $o])
                    ->concat($products->map(fn($p) => ['type' => 'product', 'model' => $p]))->values();
            @endphp

            @if($shopCardsList->count() > 0)
                <div class="product-grid" id="shopProductGrid">
                    {{-- UNIFIED SHOP GRID: OFFERS & PRODUCTS INTERLEAVED BY PRODUCT ORGANIZER ORDER --}}
                    @foreach($shopCardsList as $shopCard)
                        @if($shopCard['type'] === 'offer')
                            @php
                                $shopOffer = $shopCard['model'];
                                $soSlots = $shopOffer->normalized_blank_slots;
                                $soSlotCount = count($soSlots);
                                $soFixedCount = $shopOffer->products->sum(fn($p) => max(1, (int) ($p->pivot->quantity ?? 1)));
                                $soOrigPrice = $shopOffer->effective_original_price;
                                $soDiscPct = $shopOffer->discount_percent;
                                $soOfferUrl = route('offers.show', $shopOffer->slug);
                                $soIsFreeDelivery = $shopOffer->delivery_charge !== null && (float) $shopOffer->delivery_charge <= 0;
                            @endphp
                            <div class="product-card is-offer-card animate-fade-in-up">
                                <a href="{{ $soOfferUrl }}" class="product-card-image">
                                    @if($shopOffer->product_image)
                                        <img src="{{ asset('uploads/' . $shopOffer->product_image) }}" alt="{{ $shopOffer->title }}" width="400" height="400" decoding="async" style="object-fit: cover;">
                                    @elseif($shopOffer->image)
                                        <img src="{{ asset('uploads/' . $shopOffer->image) }}" alt="{{ $shopOffer->title }}" width="400" height="400" decoding="async" style="object-fit: cover;">
                                    @elseif($shopOffer->catalog_image_url)
                                        <img src="{{ $shopOffer->catalog_image_url }}" alt="{{ $shopOffer->title }}" width="400" height="400" decoding="async">
                                    @else
                                        <div class="shop-offer-mini-collage">
                                            @for($si = 0; $si < min(3, max(1, $soSlotCount)); $si++)
                                                <span class="shop-offer-mini-slot">＋</span>
                                            @endfor
                                        </div>
                                    @endif
                                    @if($soDiscPct > 0)
                                        <span class="product-card-badge badge-sale">-{{ $soDiscPct }}%</span>
                                    @else
                                        <span class="product-card-badge badge-new">🔥 {{ __('messages.offers_nav') }}</span>
                                    @endif
                                    <span class="shop-offer-corner-tag">
                                        🔥 {{ $shopOffer->badge_text ?: __('messages.offers_special_offer_badge') }}
                                    </span>
                                </a>
                                <div class="product-card-body product-card-body-pad">
                                    <div class="shop-card-meta-row">
                                        @if($soSlotCount > 0)
                                            <span class="pill-badge" style="font-size:0.66rem; padding:2px 7px; background:rgba(139,92,246,0.16); color:#a78bfa; border:1px solid rgba(139,92,246,0.35);">
                                                🧩 {{ __('messages.offers_custom_slots_badge', ['count' => $soSlotCount]) }}
                                            </span>
                                        @endif
                                        @if($soFixedCount > 0)
                                            <span class="pill-badge pill-size" style="font-size:0.66rem; padding:2px 7px;">
                                                📦 {{ __('messages.offers_fixed_bundle_badge', ['count' => $soFixedCount]) }}
                                            </span>
                                        @endif
                                        @if($soIsFreeDelivery)
                                            <span class="pill-badge" style="font-size:0.66rem; padding:2px 7px; background:rgba(16,185,129,0.16); color:#10b981; border:1px solid rgba(16,185,129,0.35);">
                                                🚚 {{ __('messages.free_delivery') }}
                                            </span>
                                        @endif
                                    </div>

                                    <h3 class="product-card-title" style="margin-bottom: 6px; font-size: 1.02rem; font-weight: 700; letter-spacing: -0.2px;">
                                        <a href="{{ $soOfferUrl }}">{{ $shopOffer->title }}</a>
                                    </h3>

                                    @if($shopOffer->description)
                                        <p class="shop-card-notes" title="{{ strip_tags((string) $shopOffer->description) }}">✨ {{ \Illuminate\Support\Str::limit(preg_replace('/\s+/u', ' ', trim(strip_tags((string) $shopOffer->description))), 90) }}</p>
                                    @endif

                                    <div class="product-card-price" style="margin-bottom: 14px; display: flex; gap: 6px; align-items: center;">
                                        <span class="price-current" style="font-weight: 800; font-size: 1.1rem; color: var(--accent-primary);">৳{{ number_format((float) $shopOffer->offer_price, 2) }}</span>
                                        @if($soOrigPrice)
                                            <span class="price-original" style="text-decoration: line-through; color: var(--text-muted); font-size: 0.84rem;">৳{{ number_format($soOrigPrice, 2) }}</span>
                                        @endif
                                    </div>

                                    <div class="product-card-actions" style="margin-top: auto; display: flex; gap: 6px;">
                                        @if($soSlotCount > 0)
                                            <a href="{{ $soOfferUrl }}" class="btn btn-primary btn-block product-card-cta-btn" style="flex: 1; min-width: 0; text-align:center;">
                                                🧩 {{ __('messages.offers_customize_and_buy') }}
                                            </a>
                                        @else
                                            <form action="{{ route('cart.add-offer') }}" method="POST" class="shop-offer-add-form" style="flex: 1; min-width: 0;">
                                                @csrf
                                                <input type="hidden" name="offer_id" value="{{ $shopOffer->id }}">
                                                <input type="hidden" name="quantity" value="1">
                                                <button type="submit" class="btn btn-primary btn-block product-card-cta-btn">
                                                    {{ __('messages.buy') }}
                                                </button>
                                            </form>
                                        @endif
                                        <button type="button" onclick="copyShopOfferLink('{{ $soOfferUrl }}', this)" class="btn btn-outline product-card-wish-btn" title="{{ __('messages.offers_share_link') }}" aria-label="{{ __('messages.offers_share_link') }}">
                                            🔗
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @else
                            @php $product = $shopCard['model']; @endphp
                            <div class="product-card animate-fade-in-up">
                                <a href="{{ route('product.show', $product->slug) }}" class="product-card-image" onmouseenter="let v=this.querySelector('video'); if(v) v.play()" onmouseleave="let v=this.querySelector('video'); if(v) { v.pause(); v.currentTime = 0; }">
                                    @if(is_array($product->videos) && count($product->videos) > 0)
                                        <video src="{{ asset('uploads/' . $product->videos[0]) }}" muted loop playsinline preload="none" class="hover-video"></video>
                                    @endif
                                    @if($product->image)
                                        <img src="{{ asset('uploads/' . $product->image) }}" alt="{{ $product->translated_name }}" width="400" height="400" @if($loop->index >= 4) loading="lazy" @endif decoding="async">
                                    @else
                                        <div class="img-placeholder">🛍️</div>
                                    @endif
                                    @if($product->isOnSale())
                                        <span class="product-card-badge badge-sale">-{{ $product->discount_percent }}%</span>
                                    @elseif($product->created_at->diffInDays(now()) < 7)
                                        <span class="product-card-badge badge-new">{{ __('messages.new_badge') }}</span>
                                    @endif
                                    @if(!$product->isInStock())
                                        <span class="product-card-badge badge-out">{{ __('messages.sold_out') }}</span>
                                    @endif
                                </a>
                                <div class="product-card-body product-card-body-pad">
                                    @if($product->gender_label || $product->ml_label || ($product->approved_reviews_count ?? 0) > 0)
                                        <div class="shop-card-meta-row">
                                            @if($product->gender_label)
                                                <span class="pill-badge {{ $product->gender === 'male' ? 'pill-male' : ($product->gender === 'female' ? 'pill-female' : 'pill-unisex') }}" style="font-size:0.66rem; padding:2px 7px;">{{ $product->gender === 'male' ? '♂' : ($product->gender === 'female' ? '♀' : '⚧') }} {{ __('messages.' . strtolower($product->gender)) }}</span>
                                            @endif
                                            @if($product->ml_label)
                                                <span class="pill-badge pill-size" style="font-size:0.66rem; padding:2px 7px;">🧴 {{ $product->ml_label }}</span>
                                            @endif
                                            @if(($product->approved_reviews_count ?? 0) > 0)
                                                <span class="pill-badge" style="font-size:0.66rem; padding:2px 7px; background:rgba(245,158,11,0.14); color:#fbbf24; border:1px solid rgba(245,158,11,0.32);">★ {{ number_format((float) $product->approved_reviews_avg_rating, 1) }} ({{ (int) $product->approved_reviews_count }})</span>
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
                                        <button type="button" onclick="toggleWishlist({{ $product->id }}, this)" class="btn btn-outline product-card-wish-btn" title="{{ __('messages.wishlist') }}" aria-label="{{ __('messages.add_to_wishlist') }}">
                                            <svg viewBox="0 0 24 24" width="18" height="18" stroke="currentColor" stroke-width="2" fill="none"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"></path></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endif
                    @endforeach
                </div>

                <div class="pagination-wrapper shop-desktop-pagination">
                    {{ $products->links() }}
                </div>

                @php
                    $shownNowCount = $products->count() + $shopOffersList->count();
                @endphp
                <div class="shop-mobile-load-more" id="shopMobileLoadMore"
                     data-next-url="{{ $products->nextPageUrl() ?? '' }}"
                     data-shown="{{ $shownNowCount }}"
                     data-total="{{ $combinedShopTotal }}">
                    <div class="shop-load-more-status" id="shopLoadMoreStatus">
                        {{ __('messages.showing_x_of_y', ['shown' => $shownNowCount, 'total' => $combinedShopTotal]) }}
                    </div>
                    @if($products->hasMorePages())
                        <button type="button" id="shopLoadMoreBtn" class="btn btn-outline shop-load-more-btn">
                            <span class="load-more-spinner" style="display:none;" aria-hidden="true"></span>
                            <span class="load-more-label">{{ __('messages.load_more_products') }}</span>
                        </button>
                        <div id="shopInfiniteSentinel" class="shop-infinite-sentinel" aria-hidden="true"></div>
                    @elseif($combinedShopTotal > 0)
                        <div class="shop-load-more-end">{{ __('messages.all_products_loaded') }}</div>
                    @endif
                </div>
            @else
                <div class="empty-state">
                    <div class="empty-icon">🔍</div>
                    <h3>{{ __('messages.no_products_found') }}</h3>
                    <p>{{ __('messages.adjust_filters_hint') }}</p>
                    <a href="{{ route('shop') }}" class="btn btn-outline">{{ __('messages.clear_filters') }}</a>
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
        const mobileSearchInput = document.getElementById('shopMobileSearchInput');
        const mobileSortSelect = document.getElementById('shopMobileSortSelect');
        const filterBadge = document.getElementById('shopMobileFilterBadge');
        const drawerBackdrop = document.getElementById('shopDrawerBackdrop');
        const minInput = document.getElementById('shopMinPrice');
        const maxInput = document.getElementById('shopMaxPrice');
        const catInput = document.getElementById('shopCategoryInput');
        const sortHidden = document.getElementById('shopSortHidden');
        if (!form || !resultsRoot) return;

        window.openShopFilterDrawer = function () {
            form.classList.add('is-open');
            if (drawerBackdrop) drawerBackdrop.classList.add('is-open');
            document.body.style.overflow = 'hidden';
        };

        window.closeShopFilterDrawer = function () {
            form.classList.remove('is-open');
            if (drawerBackdrop) drawerBackdrop.classList.remove('is-open');
            document.body.style.overflow = '';
        };

        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && form.classList.contains('is-open')) {
                closeShopFilterDrawer();
            }
        });

        let debounceTimer = null;
        let activeController = null;
        let loadMoreController = null;
        let isLoadingMore = false;
        let infiniteObserver = null;

        const mobileMediaQuery = window.matchMedia('(max-width: 768px)');
        const SHOP_I18N = {
            loadMore: @json(__('messages.load_more_products')),
            loadingMore: @json(__('messages.loading_more_products')),
            allLoaded: @json(__('messages.all_products_loaded')),
            showingTpl: @json(__('messages.showing_x_of_y', ['shown' => '__SHOWN__', 'total' => '__TOTAL__'])),
            tapRetry: @json(__('messages.tap_to_retry'))
        };

        function isMobileViewport() {
            return mobileMediaQuery.matches;
        }

        function disconnectInfiniteObserver() {
            if (infiniteObserver) {
                try { infiniteObserver.disconnect(); } catch (e) {}
                infiniteObserver = null;
            }
        }

        function abortLoadMore() {
            if (loadMoreController) {
                try { loadMoreController.abort(); } catch (e) {}
                loadMoreController = null;
            }
            isLoadingMore = false;
        }

        function syncChipClasses() {
            form.querySelectorAll('.shop-chip-label').forEach(lbl => {
                const inp = lbl.querySelector('input');
                if (inp) lbl.classList.toggle('is-active', !!inp.checked);
            });

            // Sync quick-filter mobile pills & active count badge
            const activeGender = form.querySelector('input[name="gender"]:checked')?.value || '';
            const activeSize = form.querySelector('input[name="size"]:checked')?.value || '';
            const activeSale = !!form.querySelector('input[name="on_sale"]')?.checked;
            let count = 0;
            if (catInput && catInput.value) count++;
            if (activeGender) count++;
            if (activeSize) count++;
            if (activeSale) count++;
            if ((minInput && minInput.value) || (maxInput && maxInput.value)) count++;
            count += form.querySelectorAll('input[name="family[]"]:checked, input[name="note[]"]:checked, input[name="occasion[]"]:checked').length;

            if (filterBadge) {
                filterBadge.textContent = String(count);
                filterBadge.style.display = count > 0 ? 'inline-flex' : 'none';
            }

            document.querySelectorAll('.shop-quick-pill').forEach(btn => {
                if (btn.dataset.quickReset) {
                    btn.classList.toggle('is-active', count === 0 && (!searchInput || !searchInput.value.trim()));
                } else if (btn.dataset.quickType === 'gender') {
                    btn.classList.toggle('is-active', activeGender === btn.dataset.quickVal);
                } else if (btn.dataset.quickType === 'size') {
                    btn.classList.toggle('is-active', activeSize.toLowerCase() === btn.dataset.quickVal);
                } else if (btn.dataset.quickType === 'on_sale') {
                    btn.classList.toggle('is-active', activeSale);
                }
            });
        }

        window.applyQuickShopFilter = function (type, val) {
            if (type === 'reset') {
                if (catInput) catInput.value = '';
                if (searchInput) searchInput.value = '';
                if (mobileSearchInput) mobileSearchInput.value = '';
                if (minInput) minInput.value = '';
                if (maxInput) maxInput.value = '';
                const gAll = form.querySelector('input[name="gender"][value=""]');
                if (gAll) gAll.checked = true;
                const sAll = form.querySelector('input[name="size"][value=""]');
                if (sAll) sAll.checked = true;
                form.querySelectorAll('input[type="checkbox"]').forEach(cb => cb.checked = false);
                form.querySelectorAll('.shop-cat-link').forEach(a => a.classList.toggle('active', a.dataset.catSlug === ''));
            } else if (type === 'gender') {
                const curr = form.querySelector('input[name="gender"]:checked')?.value || '';
                const targetVal = curr === val ? '' : val;
                const target = form.querySelector(`input[name="gender"][value="${targetVal}"]`);
                if (target) target.checked = true;
            } else if (type === 'size') {
                const curr = form.querySelector('input[name="size"]:checked')?.value || '';
                const targetVal = curr.toLowerCase() === val ? '' : val;
                const target = form.querySelector(`input[name="size"][value="${targetVal}"]`);
                if (target) target.checked = true;
            } else if (type === 'on_sale') {
                const cb = form.querySelector('input[name="on_sale"]');
                if (cb) cb.checked = !cb.checked;
            }
            syncChipClasses();
            fetchShopResults();
        };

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
            // Feed lightweight filter/search signals into first-party taste cookie (zero DB writes)
            try {
                if (typeof window.nwkTrackTaste === 'function') {
                    const gSel = form.querySelector('input[name="gender"]:checked')?.value || '';
                    const sSel = form.querySelector('input[name="size"]:checked')?.value || '';
                    const fams = Array.from(form.querySelectorAll('input[name="family[]"]:checked')).map(i => i.value);
                    const nts = Array.from(form.querySelectorAll('input[name="note[]"]:checked')).map(i => i.value);
                    const qTxt = (searchInput?.value || '').trim();
                    if (gSel || sSel || fams.length || nts.length || qTxt.length >= 3) {
                        window.nwkTrackTaste({
                            gender: gSel || undefined,
                            size: sSel || undefined,
                            family: fams.length ? fams : undefined,
                            notes: nts.length ? nts : undefined,
                            search: qTxt.length >= 3 ? qTxt : undefined,
                            weight: 2
                        });
                    }
                }
            } catch (e) {}

            const url = buildQueryUrl(customUrl);
            const fetchUrl = url + (url.includes('?') ? '&live=1' : '?live=1');

            abortLoadMore();
            disconnectInfiniteObserver();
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

        function loadMoreMobileProducts() {
            if (!isMobileViewport() || isLoadingMore) return;
            const wrap = document.getElementById('shopMobileLoadMore');
            const grid = document.getElementById('shopProductGrid');
            if (!wrap || !grid) return;

            const nextUrl = (wrap.dataset.nextUrl || '').trim();
            if (!nextUrl) {
                disconnectInfiniteObserver();
                return;
            }

            isLoadingMore = true;
            loadMoreController = new AbortController();

            const btn = document.getElementById('shopLoadMoreBtn');
            const spinner = btn ? btn.querySelector('.load-more-spinner') : null;
            const label = btn ? btn.querySelector('.load-more-label') : null;
            if (btn) btn.disabled = true;
            if (spinner) spinner.style.display = 'inline-block';
            if (label) label.textContent = SHOP_I18N.loadingMore;

            const fetchUrl = nextUrl + (nextUrl.includes('?') ? '&live=1' : '?live=1');

            fetch(fetchUrl, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' },
                signal: loadMoreController.signal
            })
            .then(r => {
                if (!r.ok) throw new Error('HTTP ' + r.status);
                return r.text();
            })
            .then(html => {
                const doc = new DOMParser().parseFromString(html, 'text/html');
                const nextGrid = doc.getElementById('shopProductGrid');
                const nextWrap = doc.getElementById('shopMobileLoadMore');

                if (nextGrid) {
                    const newCards = Array.from(nextGrid.children);
                    newCards.forEach(card => grid.appendChild(card));
                }

                const total = parseInt((nextWrap && nextWrap.dataset.total) || wrap.dataset.total || String(grid.children.length), 10);
                const shown = grid.querySelectorAll('.product-card').length;
                const upcomingUrl = nextWrap ? (nextWrap.dataset.nextUrl || '').trim() : '';

                wrap.dataset.shown = String(shown);
                wrap.dataset.total = String(total);
                wrap.dataset.nextUrl = upcomingUrl;

                const statusEl = document.getElementById('shopLoadMoreStatus');
                if (statusEl) {
                    statusEl.textContent = SHOP_I18N.showingTpl
                        .replace('__SHOWN__', String(shown))
                        .replace('__TOTAL__', String(total));
                }

                if (!upcomingUrl) {
                    disconnectInfiniteObserver();
                    if (btn) btn.remove();
                    const sentinel = document.getElementById('shopInfiniteSentinel');
                    if (sentinel) sentinel.remove();
                    if (!wrap.querySelector('.shop-load-more-end')) {
                        const endEl = document.createElement('div');
                        endEl.className = 'shop-load-more-end';
                        endEl.textContent = SHOP_I18N.allLoaded;
                        wrap.appendChild(endEl);
                    }
                } else {
                    if (btn) btn.disabled = false;
                    if (spinner) spinner.style.display = 'none';
                    if (label) label.textContent = SHOP_I18N.loadMore;
                }
            })
            .catch(err => {
                if (err.name === 'AbortError') return;
                console.error('Mobile Load More failed:', err);
                if (btn) btn.disabled = false;
                if (spinner) spinner.style.display = 'none';
                if (label) label.textContent = SHOP_I18N.tapRetry;
            })
            .finally(() => {
                isLoadingMore = false;
                loadMoreController = null;
            });
        }

        function bindMobileInfiniteScroll() {
            disconnectInfiniteObserver();
            const wrap = document.getElementById('shopMobileLoadMore');
            const btn = document.getElementById('shopLoadMoreBtn');
            const sentinel = document.getElementById('shopInfiniteSentinel');

            if (btn) {
                btn.onclick = function () {
                    loadMoreMobileProducts();
                };
            }

            if (!isMobileViewport() || !wrap || !sentinel || !wrap.dataset.nextUrl) {
                return;
            }

            if ('IntersectionObserver' in window) {
                infiniteObserver = new IntersectionObserver(entries => {
                    entries.forEach(entry => {
                        if (entry.isIntersecting && isMobileViewport() && !isLoadingMore) {
                            loadMoreMobileProducts();
                        }
                    });
                }, { rootMargin: '0px 0px 260px 0px', threshold: 0.01 });
                infiniteObserver.observe(sentinel);
            }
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
            bindMobileInfiniteScroll();
        }

        // Scroll fallback for older mobile browsers without IntersectionObserver or rapid bottom flings
        window.addEventListener('scroll', function () {
            if (!isMobileViewport() || isLoadingMore) return;
            const wrap = document.getElementById('shopMobileLoadMore');
            if (!wrap || !wrap.dataset.nextUrl) return;
            const rect = wrap.getBoundingClientRect();
            if (rect.top <= window.innerHeight + 240) {
                loadMoreMobileProducts();
            }
        }, { passive: true });

        if (typeof mobileMediaQuery.addEventListener === 'function') {
            mobileMediaQuery.addEventListener('change', bindMobileInfiniteScroll);
        }

        // Instant type-and-search (sync desktop + mobile search inputs, no Enter needed)
        if (searchInput) {
            searchInput.addEventListener('input', () => {
                if (mobileSearchInput) mobileSearchInput.value = searchInput.value;
                syncChipClasses();
                scheduleFetch(250);
            });
            searchInput.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    fetchShopResults();
                }
            });
        }
        if (mobileSearchInput) {
            mobileSearchInput.addEventListener('input', () => {
                if (searchInput) searchInput.value = mobileSearchInput.value;
                syncChipClasses();
                scheduleFetch(250);
            });
            mobileSearchInput.addEventListener('keydown', e => {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    clearTimeout(debounceTimer);
                    fetchShopResults();
                }
            });
        }
        if (mobileSortSelect) {
            mobileSortSelect.addEventListener('change', function () {
                if (sortHidden) sortHidden.value = this.value;
                const desktopSort = document.getElementById('shopSortSelect');
                if (desktopSort) desktopSort.value = this.value;
                fetchShopResults();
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
                syncChipClasses();
                fetchShopResults();
                if (window.innerWidth <= 1024) closeShopFilterDrawer();
            });
        });

        window.applyPricePreset = function (minVal, maxVal) {
            if (minInput) minInput.value = minVal;
            if (maxInput) maxInput.value = maxVal;
            fetchShopResults();
        };

        window.copyShopOfferLink = function (url, btn) {
            const copiedMsg = @json(__('messages.offers_link_copied'));
            const done = () => {
                if (btn) {
                    const orig = btn.innerHTML;
                    btn.textContent = '✓';
                    setTimeout(() => { btn.innerHTML = orig; }, 1600);
                }
                if (typeof showToast === 'function') showToast(copiedMsg, 'success');
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(url).then(done).catch(() => {
                    window.prompt('Copy link:', url);
                    done();
                });
            } else {
                window.prompt('Copy link:', url);
                done();
            }
        };

        // Delegated AJAX handler for Fixed Special Offers ordered directly from /shop
        document.addEventListener('submit', function (e) {
            const offerForm = e.target.closest('.shop-offer-add-form');
            if (!offerForm) return;
            e.preventDefault();

            const btn = offerForm.querySelector('button[type="submit"]');
            const origText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = @json(__('messages.offers_adding'));
            }

            const fd = new FormData(offerForm);
            try {
                if (window.getMetaFbc && window.getMetaFbc()) fd.append('fbc', window.getMetaFbc());
                if (window.getMetaFbp && window.getMetaFbp()) fd.append('fbp', window.getMetaFbp());
                if (window.getMetaFbclid && window.getMetaFbclid()) fd.append('fbclid', window.getMetaFbclid());
            } catch (err) {}

            fetch(offerForm.action, {
                method: 'POST',
                body: fd,
                headers: Object.assign({
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }, window.sendMetaHeaders ? window.sendMetaHeaders() : {})
            })
            .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
            .then(({ ok, data }) => {
                if (ok && data.success) {
                    if (typeof fbq === 'function' && data.product) {
                        const opts = data.event_id ? { eventID: data.event_id } : {};
                        fbq('track', 'AddToCart', {
                            content_name: data.product.name,
                            content_category: 'Special Offer',
                            content_ids: [String(data.product.id)],
                            contents: [{ id: String(data.product.id), quantity: Number(data.product.quantity || 1), item_price: Number(data.product.price || 0) }],
                            content_type: 'product',
                            num_items: Number(data.product.quantity || 1),
                            value: Number(data.product.total || 0),
                            currency: 'BDT'
                        }, opts);
                    }
                    if (typeof gtag === 'function' && data.product) {
                        gtag('event', 'add_to_cart', {
                            currency: 'BDT',
                            value: Number(data.product.total || 0),
                            items: [{
                                item_id: String(data.product.id),
                                item_name: data.product.name,
                                item_category: 'Special Offer',
                                price: Number(data.product.price || 0),
                                quantity: Number(data.product.quantity || 1)
                            }]
                        });
                    }
                    if (typeof openCheckoutSidebar === 'function') {
                        openCheckoutSidebar();
                    } else {
                        window.location.href = '{{ route("cart.index") }}';
                    }
                } else {
                    if (typeof showToast === 'function') showToast(data.message || 'Could not add offer.', 'error');
                    else alert(data.message || 'Could not add offer.');
                }
            })
            .catch(() => alert('Network error. Please try again.'))
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = origText;
                }
            });
        });

        bindSortAndPagination();
    })();
</script>
@if(request()->filled('search'))
<script>
    if (typeof fbq === 'function') {
        const searchOpts = '{{ $searchEventId ?? '' }}' ? { eventID: '{{ $searchEventId }}' } : {};
        fbq('track', 'Search', {
            search_string: @json((string) request('search'))
        }, searchOpts);
    }
</script>
@endif
@endpush
