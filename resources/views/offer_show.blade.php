@extends('layouts.app')

@section('title', $offer->title)
@section('meta_description', $shareMetaDesc)
@if($offer->primary_image_url)
@section('meta_image', $offer->primary_image_url)
@endif
@section('canonical', route('offers.show', $offer->slug))

@section('content')
@php
    $categoryNameMap = \App\Models\Category::pluck('name', 'id')->toArray();
    $slots = $offer->normalized_blank_slots;
    $slotCount = count($slots);
    $origPrice = $offer->effective_original_price;
    $saveAmt = ($origPrice !== null && $origPrice > (float) $offer->offer_price)
        ? ($origPrice - (float) $offer->offer_price)
        : 0;
    $discPct = $offer->discount_percent;
    $deliveryFee = $offer->delivery_charge !== null ? (float) $offer->delivery_charge : $globalDelivery;

    $pickerCatalog = $pickerProducts->map(function ($p) {
        $ml = $p->resolvedBottleMl();
        $imgRel = $p->image;
        if (!$imgRel && is_array($p->gallery) && !empty($p->gallery[0])) {
            $imgRel = $p->gallery[0];
        }
        $imgUrl = '';
        if (!empty($imgRel)) {
            $imgUrl = preg_match('#^(?:https?:)?//#i', (string) $imgRel)
                ? (string) $imgRel
                : asset('uploads/' . ltrim((string) $imgRel, '/'));
        }
        return [
            'id' => $p->id,
            'name' => $p->name,
            'slug' => $p->slug,
            'category_id' => $p->category_id ? (int) $p->category_id : null,
            'category_name' => $p->category?->name ?? '',
            'gender' => strtolower((string) ($p->gender ?: 'unisex')),
            'bottle_size' => strtolower(trim((string) ($p->bottle_size ?? ''))),
            'ml_string' => $ml !== null ? ($ml . 'ml') : '',
            'ml_label' => $p->ml_label ?? '',
            'price' => (float) $p->display_price,
            'stock' => (int) $p->stock,
            'notes' => (string) ($p->scent_notes ?? ''),
            'image' => $imgUrl,
            'bottle_option' => $p->resolvedBottleTypeOption(),
            'default_bottle' => $p->resolvedDefaultBottleType(),
        ];
    })->values()->all();

    $fixedBottleDefaults = [];
    foreach ($offer->products as $fp) {
        $fixedBottleDefaults[$fp->id] = [
            'option' => $fp->resolvedBottleTypeOption(),
            'default' => $fp->resolvedDefaultBottleType(),
            'initial' => $prefilledFixedBottles[$fp->id] ?? $fp->resolvedDefaultBottleType(),
            'name' => $fp->name,
        ];
    }

    $offerShowConfig = [
        'id' => $offer->id,
        'slug' => $offer->slug,
        'title' => $offer->title,
        'price' => (float) $offer->offer_price,
        'baseUrl' => route('offers.show', $offer->slug),
        'slots' => $slots,
        'prefilledSlots' => $prefilledSlots,
        'fixedDefaults' => $fixedBottleDefaults,
    ];

    $offerUiStrings = [
        'orderNow' => __('messages.offers_order_now'),
        'selectRemaining' => __('messages.offers_select_remaining_slots', ['count' => '__N__']),
        'adding' => __('messages.offers_adding'),
        'slotEmptyCta' => __('messages.offers_slot_empty_cta'),
        'change' => __('messages.offers_slot_change'),
        'pickBtn' => __('messages.offers_slot_pick_btn'),
        'noMatch' => __('messages.offers_slot_no_match'),
        'spray' => __('messages.bottle_type_spray'),
        'rollOn' => __('messages.bottle_type_roll_on'),
        'copied' => __('messages.offers_link_copied'),
        'copyLink' => __('messages.offers_copy_share_link'),
        'expired' => __('messages.offers_expired'),
    ];
@endphp

<section class="offer-detail-page">
    <div class="container">
        {{-- BREADCRUMB --}}
        <nav class="offer-detail-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('home') }}">{{ __('messages.home') }}</a>
            <span>/</span>
            <a href="{{ route('offers.index') }}">{{ __('messages.offers_back_to_all') }}</a>
            <span>/</span>
            <span class="is-current">{{ $offer->title }}</span>
        </nav>

        {{-- ADMIN PREVIEW NOTICE IF INACTIVE/EXPIRED --}}
        @if(!$offer->is_live)
            <div class="offer-shared-banner" style="background:rgba(245,158,11,0.12); border-color:rgba(245,158,11,0.4);">
                <span style="font-size:1.3rem;">👁️</span>
                <div>
                    <strong style="color:#f59e0b; display:block;">Admin Preview Mode ({{ $offer->status_label }})</strong>
                    <span style="font-size:0.84rem; color:var(--text-secondary);">This offer is currently {{ strtolower($offer->status_label) }} and only visible to administrators.</span>
                </div>
            </div>
        @endif

        {{-- SHARED CUSTOMIZATION BANNER --}}
        @if($isSharedCustomization)
            <div class="offer-shared-banner" id="offerSharedLoadedBanner">
                <span style="font-size:1.4rem;">✨</span>
                <div style="flex:1;">
                    <strong style="color:#10b981; display:block; font-size:0.94rem;">{{ __('messages.offers_shared_banner_title') }}</strong>
                    <span style="font-size:0.84rem; color:var(--text-secondary);">{{ __('messages.offers_shared_banner_sub') }}</span>
                </div>
                @if($slotCount > 0)
                    <button type="button" class="btn btn-outline btn-sm" style="font-size:0.76rem; white-space:nowrap;" onclick="resetAllOfferSlots()">
                        ↺ {{ __('messages.offers_reset_selection') }}
                    </button>
                @endif
            </div>
        @endif

        {{-- MAIN 2-COLUMN OFFER SHOW LAYOUT --}}
        <div class="offer-detail-grid">
            {{-- LEFT COLUMN: VISUAL BANNER / INTERACTIVE SLOT COLLAGE --}}
            <div class="offer-detail-visual-col">
                <div class="offer-detail-media-card">
                    <div class="offer-detail-media-stage">
                        @if($offer->image)
                            <img src="{{ asset('uploads/' . $offer->image) }}" alt="{{ $offer->title }}" class="offer-detail-hero-img">
                        @elseif($offer->product_image)
                            <img src="{{ asset('uploads/' . $offer->product_image) }}" alt="{{ $offer->title }}" class="offer-detail-hero-img" style="aspect-ratio:1/1; object-fit:cover;">
                        @else
                            <div class="offer-collage-grid offer-detail-collage">
                                @foreach($offer->products->take(6) as $fp)
                                    <a href="{{ route('product.show', $fp->slug) }}" class="offer-collage-tile" title="{{ $fp->name }}">
                                        @if($fp->image)
                                            <img src="{{ asset('uploads/' . $fp->image) }}" alt="{{ $fp->name }}">
                                        @else
                                            <span style="font-size:1.9rem;">🧴</span>
                                        @endif
                                        @if(($fp->pivot->quantity ?? 1) > 1)
                                            <span style="position:absolute; top:4px; right:4px; background:var(--accent-primary); color:#fff; font-size:0.66rem; font-weight:800; padding:1px 6px; border-radius:999px;">×{{ $fp->pivot->quantity }}</span>
                                        @endif
                                    </a>
                                @endforeach
                                @foreach($slots as $blankSlotPreview)
                                    @php
                                        $tileDefaultSize = $blankSlotPreview['allowed_bottle_size'] ? strtoupper($blankSlotPreview['allowed_bottle_size']) : 'PICK';
                                    @endphp
                                    <button type="button"
                                            class="offer-collage-tile is-blank-tile"
                                            id="offerCollageSlot_{{ $offer->id }}_{{ $blankSlotPreview['index'] }}"
                                            data-default-size="{{ $tileDefaultSize }}"
                                            data-default-label="{{ $blankSlotPreview['label'] }}"
                                            title="{{ $blankSlotPreview['label'] }}"
                                            aria-label="{{ $blankSlotPreview['label'] }}"
                                            onclick="openOfferSlotPicker({{ $blankSlotPreview['index'] }})">
                                        <span style="font-size:1.35rem; line-height:1;">＋</span>
                                        <span>{{ $tileDefaultSize }}</span>
                                    </button>
                                @endforeach
                            </div>
                        @endif

                        <div class="offer-badges-overlay">
                            <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                @if($offer->badge_text)
                                    <span class="offer-pill offer-pill-hot">{{ $offer->badge_text }}</span>
                                @else
                                    <span class="offer-pill offer-pill-hot">🔥 {{ __('messages.offers_special_offer_badge') }}</span>
                                @endif
                                @if($discPct > 0)
                                    <span class="offer-pill offer-pill-save">-{{ $discPct }}% {{ __('messages.off') }}</span>
                                @endif
                            </div>
                            <div>
                                @if($deliveryFee <= 0)
                                    <span class="offer-pill offer-pill-free" style="background:rgba(16,185,129,0.92); color:#022c22;">🚚 {{ __('messages.free_delivery') }}</span>
                                @else
                                    <span class="offer-pill" style="background:rgba(15,23,42,0.84); color:#f8fafc;">🚚 ৳{{ number_format($deliveryFee, 0) }}</span>
                                @endif
                            </div>
                        </div>
                    </div>

                    @if($offer->expires_at)
                        <div class="offer-countdown-bar" data-offer-countdown="{{ $offer->expires_at->getTimestampMs() }}">
                            <span>⏰ {{ __('messages.offers_ends_in') }}</span>
                            <span class="offer-countdown-clock">--d : --h : --m : --s</span>
                        </div>
                    @endif

                    {{-- INTERACTIVE MINI SLOT VISUALIZER BELOW BANNER IMAGE WHEN BOTH IMAGE & SLOTS EXIST --}}
                    @if(($offer->image || $offer->product_image) && $slotCount > 0)
                        <div style="padding:14px 16px; border-top:1px solid var(--border-color); background:var(--bg-secondary);">
                            <div style="font-size:0.74rem; font-weight:800; text-transform:uppercase; letter-spacing:0.5px; color:var(--text-muted); margin-bottom:10px;">
                                🧩 {{ __('messages.offers_custom_slots_title') }} ({{ $slotCount }})
                            </div>
                            <div style="display:flex; gap:10px; flex-wrap:wrap; align-items:center;">
                                @foreach($slots as $blankSlotPreview)
                                    @php
                                        $tileDefaultSize = $blankSlotPreview['allowed_bottle_size'] ? strtoupper($blankSlotPreview['allowed_bottle_size']) : 'PICK';
                                    @endphp
                                    <button type="button"
                                            class="offer-collage-tile is-blank-tile"
                                            style="width:76px; height:76px;"
                                            id="offerCollageSlot_{{ $offer->id }}_{{ $blankSlotPreview['index'] }}"
                                            data-default-size="{{ $tileDefaultSize }}"
                                            data-default-label="{{ $blankSlotPreview['label'] }}"
                                            title="{{ $blankSlotPreview['label'] }}"
                                            onclick="openOfferSlotPicker({{ $blankSlotPreview['index'] }})">
                                        <span style="font-size:1.2rem; line-height:1;">＋</span>
                                        <span>{{ $tileDefaultSize }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>

                {{-- TRUST HIGHLIGHTS --}}
                <div class="offer-detail-trust-grid">
                    <div class="offer-trust-box">
                        <span>💵</span>
                        <span>{{ __('messages.cash_on_delivery') }}</span>
                    </div>
                    <div class="offer-trust-box">
                        <span>🧴</span>
                        <span>{{ __('messages.bottle_type_spray') }} &amp; {{ __('messages.bottle_type_roll_on') }}</span>
                    </div>
                    <div class="offer-trust-box">
                        <span>🚚</span>
                        <span>{{ $deliveryFee <= 0 ? __('messages.free_delivery') : (__('messages.shipping') . ' ৳' . number_format($deliveryFee, 0)) }}</span>
                    </div>
                </div>
            </div>

            {{-- RIGHT COLUMN: CUSTOMIZER, ORDER CTA & SHAREABLE LINK --}}
            <div class="offer-detail-info-col">
                <form action="{{ route('cart.add-offer') }}" method="POST" id="singleOfferAddForm" class="offer-detail-form-card">
                    @csrf
                    <input type="hidden" name="offer_id" value="{{ $offer->id }}">
                    <input type="hidden" name="quantity" value="1">
                    <div id="offerHiddenInputs"></div>

                    <div>
                        <h1 class="offer-detail-title">{{ $offer->title }}</h1>

                        {{-- PRICE BLOCK --}}
                        <div class="offer-detail-price-box">
                            <span class="offer-detail-price-now">৳{{ number_format((float) $offer->offer_price, 0) }}</span>
                            @if($origPrice)
                                <span class="offer-detail-price-was">৳{{ number_format($origPrice, 0) }}</span>
                            @endif
                            @if($saveAmt > 0)
                                <span class="offer-detail-save-pill">
                                    {{ __('messages.offers_save_amount', ['amount' => number_format($saveAmt, 0)]) }}
                                </span>
                            @endif
                        </div>

                        @if($offer->description)
                            <div class="offer-detail-desc">{!! nl2br(e(trim((string) $offer->description))) !!}</div>
                        @endif
                    </div>

                    {{-- FIXED INCLUDED PRODUCTS --}}
                    @if($offer->products->count() > 0)
                        <div class="offer-items-block">
                            <div class="offer-block-heading">📦 {{ __('messages.offers_included_products') }}</div>
                            @foreach($offer->products as $fp)
                                @php
                                    $fpQty = max(1, (int) ($fp->pivot->quantity ?? 1));
                                    $fpBottleOpt = $fp->resolvedBottleTypeOption();
                                    $fpInitialBottle = $prefilledFixedBottles[$fp->id] ?? $fp->resolvedDefaultBottleType();
                                @endphp
                                <div class="offer-fixed-item">
                                    <a href="{{ route('product.show', $fp->slug) }}" class="offer-fixed-thumb">
                                        @if($fp->image)
                                            <img src="{{ asset('uploads/' . $fp->image) }}" alt="{{ $fp->name }}">
                                        @else
                                            <span>🧴</span>
                                        @endif
                                    </a>
                                    <div style="flex:1; min-width:0;">
                                        <a href="{{ route('product.show', $fp->slug) }}" style="display:block; font-size:0.88rem; font-weight:700; color:var(--text-primary); line-height:1.35;">
                                            {{ $fp->name }}
                                        </a>
                                        <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:5px;">
                                            @if($fp->ml_label)
                                                <span class="offer-slot-rule-chip">{{ $fp->ml_label }}</span>
                                            @endif
                                            <span style="font-size:0.74rem; color:var(--text-muted); font-weight:700;">×{{ $fpQty }}</span>
                                            @if($fpBottleOpt === 'both')
                                                <input type="hidden" name="fixed_bottle_types[{{ $fp->id }}]" id="fixedBottleInput_{{ $fp->id }}" value="{{ $fpInitialBottle }}">
                                                <div class="cart-bottle-switcher" style="margin-top:0;">
                                                    <button type="button" class="cart-bottle-pill {{ $fpInitialBottle === 'spray' ? 'is-active' : '' }}" onclick="setFixedBottle({{ $fp->id }}, 'spray', this)">💨 {{ __('messages.bottle_type_spray') }}</button>
                                                    <button type="button" class="cart-bottle-pill is-roll-on {{ $fpInitialBottle === 'roll_on' ? 'is-active' : '' }}" onclick="setFixedBottle({{ $fp->id }}, 'roll_on', this)">🫧 {{ __('messages.bottle_type_roll_on') }}</button>
                                                </div>
                                            @elseif($fpBottleOpt === 'roll_on')
                                                <input type="hidden" name="fixed_bottle_types[{{ $fp->id }}]" value="roll_on">
                                                <span class="bottle-type-badge is-roll-on">🫧 {{ __('messages.bottle_type_roll_on') }}</span>
                                            @else
                                                <span class="bottle-type-badge is-spray">💨 {{ __('messages.bottle_type_spray') }}</span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- CUSTOM BLANK PRODUCT SLOTS --}}
                    @if($slotCount > 0)
                        <div class="offer-items-block">
                            <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap;">
                                <div class="offer-block-heading">🧩 {{ __('messages.offers_custom_slots_title') }} ({{ $slotCount }})</div>
                                <button type="button" id="offerResetSlotsBtn" class="offer-desc-toggle" style="display:none; font-size:0.75rem;" onclick="resetAllOfferSlots()">
                                    ↺ {{ __('messages.offers_reset_selection') }}
                                </button>
                            </div>
                            @foreach($slots as $slot)
                                @php
                                    $slotIdx = $slot['index'];
                                    $slotCatName = !empty($slot['allowed_category_id']) ? ($categoryNameMap[$slot['allowed_category_id']] ?? null) : null;
                                @endphp
                                <div class="offer-slot-card" id="offerSlotCard_{{ $slotIdx }}">
                                    <div class="offer-slot-header" style="cursor:pointer;" onclick="openOfferSlotPicker({{ $slotIdx }})">
                                        <span class="offer-slot-title">🧩 {{ $slot['label'] }}</span>
                                        <div class="offer-slot-rules">
                                            @if(!empty($slot['allowed_bottle_size']))
                                                <span class="offer-slot-rule-chip">{{ strtoupper($slot['allowed_bottle_size']) }}</span>
                                            @endif
                                            @if($slotCatName)
                                                <span class="offer-slot-rule-chip">{{ $slotCatName }}</span>
                                            @endif
                                            @if($slot['max_price'] !== null)
                                                <span class="offer-slot-rule-chip">≤ ৳{{ number_format((float) $slot['max_price'], 0) }}</span>
                                            @endif
                                        </div>
                                    </div>
                                    <div id="offerSlotBody_{{ $slotIdx }}">
                                        <button type="button" class="offer-slot-pick-btn" onclick="openOfferSlotPicker({{ $slotIdx }})">
                                            {{ __('messages.offers_slot_empty_cta') }}
                                        </button>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- PRIMARY ORDER BUTTON --}}
                    <button type="submit" id="offerSubmitBtn" class="btn btn-primary btn-block" style="padding:14px 20px; font-weight:800; font-size:1rem;">
                        @if($slotCount > 0)
                            {{ __('messages.offers_select_remaining_slots', ['count' => $slotCount]) }}
                        @else
                            🛒 {{ __('messages.offers_order_now') }} — ৳{{ number_format((float) $offer->offer_price, 0) }}
                        @endif
                    </button>

                    @php
                        $offerBuyWaEnabled = ($settings['buy_via_whatsapp_enabled'] ?? '1') === '1';
                        $offerRawWa = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
                        $offerWaDigits = preg_replace('/[^0-9]/', '', $offerRawWa);
                        if (strlen($offerWaDigits) === 11 && str_starts_with($offerWaDigits, '01')) {
                            $offerWaDigits = '88' . $offerWaDigits;
                        }
                        $showOfferWa = $offerBuyWaEnabled && $offerWaDigits !== '';

                        $offerBuyMsgEnabled = ($settings['buy_via_messenger_enabled'] ?? '1') === '1';
                        $offerRawMsg = trim((string) ($settings['messenger_username'] ?? ''));
                        $showOfferMsg = $offerBuyMsgEnabled && $offerRawMsg !== '';
                        $offerMsgBase = $showOfferMsg
                            ? (preg_match('/^https?:\/\//i', $offerRawMsg) ? rtrim($offerRawMsg, '/') : ('https://m.me/' . ltrim($offerRawMsg, '@/')))
                            : '';
                    @endphp
                    @if($showOfferWa || $showOfferMsg)
                        <div style="display:flex; gap:8px; flex-wrap:wrap;">
                            @if($showOfferWa)
                                <button type="button" onclick="orderOfferViaChat('whatsapp')" class="btn btn-sm btn-chat-wa" style="flex:1; min-width:150px; padding:10px 14px; font-size:0.84rem; justify-content:center;">
                                    🟢 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_whatsapp') : ($settings['buy_via_whatsapp_label'] ?? __('messages.buy_via_whatsapp')) }}
                                </button>
                            @endif
                            @if($showOfferMsg)
                                <button type="button" onclick="orderOfferViaChat('messenger')" class="btn btn-sm btn-chat-msg" style="flex:1; min-width:150px; padding:10px 14px; font-size:0.84rem; justify-content:center;">
                                    🔵 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_messenger') : ($settings['buy_via_messenger_label'] ?? __('messages.buy_via_messenger')) }}
                                </button>
                            @endif
                        </div>
                    @endif

                    {{-- SHAREABLE / CUSTOMIZABLE LINK CARD --}}
                    <div class="offer-share-box">
                        <div style="display:flex; align-items:center; justify-content:space-between; gap:8px; flex-wrap:wrap;">
                            <div style="font-size:0.86rem; font-weight:800; color:var(--text-primary);">
                                🔗 {{ __('messages.offers_share_section_title') }}
                            </div>
                            <span id="offerShareCustomBadge" class="offer-slot-rule-chip" style="display:none; background:rgba(16,185,129,0.16); color:#10b981; border-color:rgba(16,185,129,0.35);">
                                ✓ Customized Link Ready
                            </span>
                        </div>
                        <p style="margin:0; font-size:0.78rem; color:var(--text-secondary); line-height:1.5;">
                            {{ __('messages.offers_share_section_sub') }}
                        </p>
                        <div class="offer-share-input-row">
                            <input type="text" readonly id="offerLiveShareUrl" class="form-control" value="{{ request()->fullUrl() }}" onclick="this.select()" aria-label="Shareable offer link">
                            <button type="button" id="offerCopyLinkBtn" class="btn btn-primary btn-sm" style="white-space:nowrap; font-weight:700; padding:8px 14px;" onclick="copyCurrentOfferShareLink(this)">
                                📋 {{ __('messages.offers_copy_share_link') }}
                            </button>
                        </div>
                        <div class="offer-share-actions">
                            <a href="#" id="offerShareWhatsappBtn" target="_blank" rel="noopener" class="offer-share-wa-btn">
                                💬 {{ __('messages.offers_share_whatsapp') }}
                            </a>
                            <button type="button" class="btn btn-outline btn-sm" style="padding:8px 14px; font-size:0.8rem; font-weight:700;" onclick="nativeShareCurrentOffer()">
                                📤 {{ __('messages.offers_share_native') }}
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>

        {{-- OTHER SPECIAL OFFERS --}}
        @if($otherOffers->isNotEmpty())
            <div style="margin-top:46px; padding-top:30px; border-top:1px solid var(--border-color);">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:10px; flex-wrap:wrap; margin-bottom:20px;">
                    <h2 style="margin:0; font-size:1.35rem; font-weight:900; color:var(--text-primary);">🔥 {{ __('messages.offers_other_deals') }}</h2>
                    <a href="{{ route('offers.index') }}" class="btn btn-outline btn-sm">{{ __('messages.offers_back_to_all') }} →</a>
                </div>
                <div class="product-grid">
                    @foreach($otherOffers as $other)
                        <div class="product-card is-offer-card">
                            <a href="{{ route('offers.show', $other->slug) }}" class="product-card-image">
                                @if($other->catalog_image_url)
                                    <img src="{{ $other->catalog_image_url }}" alt="{{ $other->title }}" loading="lazy" @if($other->product_image) style="object-fit:cover;" @endif>
                                @else
                                    <div class="img-placeholder">🔥</div>
                                @endif
                                @if($other->discount_percent > 0)
                                    <span class="product-card-badge badge-sale">-{{ $other->discount_percent }}%</span>
                                @else
                                    <span class="product-card-badge badge-new">🔥 {{ __('messages.offers_nav') }}</span>
                                @endif
                            </a>
                            <div class="product-card-body product-card-body-pad">
                                <h3 class="product-card-title" style="margin-bottom:8px; font-size:1rem;">
                                    <a href="{{ route('offers.show', $other->slug) }}">{{ $other->title }}</a>
                                </h3>
                                <div class="product-card-price" style="margin-bottom:12px; display:flex; gap:6px; align-items:center;">
                                    <span class="price-current" style="font-weight:800; color:var(--accent-primary);">৳{{ number_format((float) $other->offer_price, 0) }}</span>
                                    @if($other->effective_original_price)
                                        <span class="price-original" style="text-decoration:line-through; color:var(--text-muted); font-size:0.84rem;">৳{{ number_format($other->effective_original_price, 0) }}</span>
                                    @endif
                                </div>
                                <a href="{{ route('offers.show', $other->slug) }}" class="btn btn-primary btn-block btn-sm" style="margin-top:auto;">
                                    {{ $other->hasBlankSlots() ? '🧩 ' . __('messages.offers_customize_and_buy') : '👁️ ' . __('messages.offers_view_details') }}
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</section>

{{-- CUSTOM BLANK SLOT PRODUCT PICKER MODAL --}}
@if($slotCount > 0)
<div class="offer-picker-backdrop" id="offerSlotPickerModal" role="dialog" aria-modal="true" aria-labelledby="offerPickerTitle">
    <div class="offer-picker-dialog">
        <div class="offer-picker-header">
            <div>
                <h3 id="offerPickerTitle" style="margin:0; font-size:1.05rem; font-weight:800; color:var(--text-primary);">
                    {{ __('messages.offers_slot_pick_modal_title') }}
                </h3>
                <div id="offerPickerSub" style="font-size:0.76rem; color:var(--text-muted); margin-top:2px;"></div>
            </div>
            <button type="button" onclick="closeOfferSlotPicker()" aria-label="Close" style="background:none; border:none; color:var(--text-muted); font-size:1.5rem; cursor:pointer; line-height:1;">&times;</button>
        </div>

        <div class="offer-picker-controls">
            <input type="text" id="offerPickerSearch" class="form-control" placeholder="🔍 {{ __('messages.offers_slot_search_placeholder') }}" autocomplete="off" oninput="renderOfferPickerGrid()">
            <div style="display:flex; gap:6px; flex-wrap:wrap; align-items:center;">
                <button type="button" class="combo-gender-tab active" data-picker-gender="all" onclick="setOfferPickerGender('all', this)">{{ __('messages.all') }}</button>
                <button type="button" class="combo-gender-tab" data-picker-gender="male" onclick="setOfferPickerGender('male', this)">♂ {{ __('messages.male') }}</button>
                <button type="button" class="combo-gender-tab" data-picker-gender="female" onclick="setOfferPickerGender('female', this)">♀ {{ __('messages.female') }}</button>
                <button type="button" class="combo-gender-tab" data-picker-gender="unisex" onclick="setOfferPickerGender('unisex', this)">⚧ {{ __('messages.unisex') }}</button>
            </div>
        </div>

        <div class="offer-picker-body">
            <div class="offer-picker-grid" id="offerPickerGrid"></div>
        </div>
    </div>
</div>
@endif

@push('scripts')
<script>
(function() {
    const PICKER_CATALOG = @json($pickerCatalog);
    const CFG = @json($offerShowConfig);
    const UI = @json($offerUiStrings);

    const selectedSlots = {}; // slotIdx -> { product, bottleType }
    const fixedBottles = {};  // productId -> 'spray' | 'roll_on'
    Object.keys(CFG.fixedDefaults || {}).forEach(pid => {
        fixedBottles[pid] = CFG.fixedDefaults[pid].initial || CFG.fixedDefaults[pid].default || 'spray';
    });

    let modalSlotIdx = null;
    let modalGenderFilter = 'all';

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function productMatchesSlot(prod, slot) {
        if (!prod) return false;
        if (slot.allowed_category_id && Number(prod.category_id) !== Number(slot.allowed_category_id)) return false;
        if (slot.allowed_bottle_size) {
            const want = String(slot.allowed_bottle_size).toLowerCase();
            if (want === 'combo') {
                const isCombo = prod.bottle_size === 'combo' || prod.name.toLowerCase().includes('combo');
                if (!isCombo) return false;
            } else if (prod.bottle_size !== want && prod.ml_string !== want) {
                return false;
            }
        }
        if (slot.max_price !== null && slot.max_price !== undefined && Number(prod.price) > Number(slot.max_price)) return false;
        return true;
    }

    function buildLiveShareUrl() {
        const params = new URLSearchParams();
        const slots = CFG.slots || [];
        let hasCustomSlots = false;

        if (slots.length > 0) {
            const tokens = slots.map(slot => {
                const pick = selectedSlots[slot.index];
                if (!pick || !pick.product) return '';
                hasCustomSlots = true;
                const code = pick.bottleType === 'roll_on' ? 'r' : 's';
                return `${pick.product.id}:${code}`;
            });
            if (hasCustomSlots) {
                params.set('s', tokens.join(','));
            }
        }

        const fbPairs = [];
        Object.keys(CFG.fixedDefaults || {}).forEach(pid => {
            const meta = CFG.fixedDefaults[pid];
            const cur = fixedBottles[pid] || meta.default;
            if (meta.option === 'both' && cur !== meta.default) {
                fbPairs.push(`${pid}:${cur === 'roll_on' ? 'r' : 's'}`);
            }
        });
        if (fbPairs.length > 0) {
            params.set('fb', fbPairs.join(','));
        }

        const qs = params.toString();
        return qs ? `${CFG.baseUrl}?${qs}` : CFG.baseUrl;
    }

    function syncShareLinkUI(pushHistory) {
        const shareUrl = buildLiveShareUrl();
        const input = document.getElementById('offerLiveShareUrl');
        const waBtn = document.getElementById('offerShareWhatsappBtn');
        const customBadge = document.getElementById('offerShareCustomBadge');
        const resetBtn = document.getElementById('offerResetSlotsBtn');

        const isCustomized = shareUrl !== CFG.baseUrl;
        if (input) input.value = shareUrl;
        if (customBadge) customBadge.style.display = isCustomized ? 'inline-flex' : 'none';
        if (resetBtn) resetBtn.style.display = Object.keys(selectedSlots).length > 0 ? 'inline-block' : 'none';

        if (waBtn) {
            const pickedSummary = (CFG.slots || [])
                .map(slot => {
                    const pick = selectedSlots[slot.index];
                    if (!pick) return null;
                    const bt = pick.bottleType === 'roll_on' ? UI.rollOn : UI.spray;
                    return `• ${pick.product.name} (${bt})`;
                })
                .filter(Boolean);

            let msg = `🔥 ${CFG.title} — ৳${Math.round(CFG.price)}`;
            if (pickedSummary.length > 0) {
                msg += `\n\n${pickedSummary.join('\n')}`;
            }
            msg += `\n\n👉 ${shareUrl}`;
            waBtn.href = `https://wa.me/?text=${encodeURIComponent(msg)}`;
        }

        if (pushHistory && window.history && window.history.replaceState) {
            try {
                window.history.replaceState({}, '', shareUrl);
            } catch (e) {}
        }
    }

    window.setFixedBottle = function(productId, type, btn) {
        fixedBottles[String(productId)] = type;
        const inp = document.getElementById(`fixedBottleInput_${productId}`);
        if (inp) inp.value = type;
        const wrap = btn?.closest('.cart-bottle-switcher');
        if (wrap) {
            wrap.querySelectorAll('.cart-bottle-pill').forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
        }
        syncShareLinkUI(true);
    };

    window.openOfferSlotPicker = function(slotIndex) {
        const slot = (CFG.slots || [])[slotIndex];
        if (!slot) return;

        modalSlotIdx = slotIndex;
        modalGenderFilter = 'all';

        const titleEl = document.getElementById('offerPickerTitle');
        const subEl = document.getElementById('offerPickerSub');
        const searchEl = document.getElementById('offerPickerSearch');

        if (titleEl) titleEl.textContent = slot.label || UI.pickBtn;
        const hints = [];
        if (slot.allowed_bottle_size) hints.push(slot.allowed_bottle_size.toUpperCase());
        if (slot.max_price !== null && slot.max_price !== undefined) hints.push('≤ ৳' + Math.round(slot.max_price));
        if (subEl) subEl.textContent = hints.length ? hints.join(' · ') : CFG.title;
        if (searchEl) searchEl.value = '';

        document.querySelectorAll('#offerSlotPickerModal [data-picker-gender]').forEach(b => {
            b.classList.toggle('active', b.dataset.pickerGender === 'all');
        });

        renderOfferPickerGrid();

        const modal = document.getElementById('offerSlotPickerModal');
        if (modal) {
            modal.classList.add('is-open');
            document.body.style.overflow = 'hidden';
            setTimeout(() => searchEl?.focus(), 60);
        }
    };

    window.closeOfferSlotPicker = function() {
        const modal = document.getElementById('offerSlotPickerModal');
        if (modal) modal.classList.remove('is-open');
        document.body.style.overflow = '';
    };

    window.setOfferPickerGender = function(gender, btn) {
        modalGenderFilter = gender || 'all';
        document.querySelectorAll('#offerSlotPickerModal [data-picker-gender]').forEach(b => b.classList.remove('active'));
        if (btn) btn.classList.add('active');
        renderOfferPickerGrid();
    };

    window.renderOfferPickerGrid = function() {
        const grid = document.getElementById('offerPickerGrid');
        if (!grid || modalSlotIdx === null) return;

        const slot = (CFG.slots || [])[modalSlotIdx];
        if (!slot) return;

        const q = (document.getElementById('offerPickerSearch')?.value || '').trim().toLowerCase();
        const matches = PICKER_CATALOG.filter(p => {
            if (!productMatchesSlot(p, slot)) return false;
            if (modalGenderFilter !== 'all' && p.gender !== modalGenderFilter) return false;
            if (q) {
                const hay = (p.name + ' ' + p.category_name + ' ' + p.ml_label + ' ' + p.notes).toLowerCase();
                if (!hay.includes(q)) return false;
            }
            return true;
        });

        grid.innerHTML = '';
        if (matches.length === 0) {
            grid.innerHTML = `<div style="grid-column:1 / -1; text-align:center; padding:32px 12px; color:var(--text-muted);">${esc(UI.noMatch)}</div>`;
            return;
        }

        matches.forEach((p, idx) => {
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'offer-picker-item';
            btn.onclick = () => selectOfferSlotProduct(modalSlotIdx, p.id);

            const thumb = document.createElement('div');
            thumb.className = 'offer-picker-thumb';
            if (p.image) {
                const img = document.createElement('img');
                img.src = p.image;
                img.alt = p.name || '';
                img.decoding = 'async';
                if (idx >= 9) img.loading = 'lazy';
                img.onerror = function() {
                    thumb.innerHTML = '<span style="font-size:2.2rem;">🧴</span>';
                };
                thumb.appendChild(img);
            } else {
                thumb.innerHTML = '<span style="font-size:2.2rem;">🧴</span>';
            }

            const info = document.createElement('div');
            info.className = 'offer-picker-info';
            info.innerHTML = `
                <div class="offer-picker-name">${esc(p.name)}</div>
                <div class="offer-picker-meta">
                    ${p.ml_label ? `<span class="offer-slot-rule-chip">${esc(p.ml_label)}</span>` : ''}
                    <span class="offer-picker-price">৳${Math.round(p.price)}</span>
                </div>
                <div class="offer-picker-cta">
                    <span class="btn btn-primary btn-sm btn-block" style="padding:6px 8px; font-size:0.75rem; font-weight:700;">${esc(UI.pickBtn)}</span>
                </div>
            `;

            btn.appendChild(thumb);
            btn.appendChild(info);
            grid.appendChild(btn);
        });
    };

    window.selectOfferSlotProduct = function(slotIndex, productId, explicitBottleType, skipHistory) {
        const prod = PICKER_CATALOG.find(p => Number(p.id) === Number(productId));
        if (!prod) return;

        let resolvedBottle = prod.bottle_option === 'roll_on'
            ? 'roll_on'
            : (prod.bottle_option === 'both' ? (explicitBottleType || prod.default_bottle || 'spray') : 'spray');

        selectedSlots[slotIndex] = { product: prod, bottleType: resolvedBottle };
        renderSlotCard(slotIndex);
        syncFormState();
        syncShareLinkUI(!skipHistory);
        if (!skipHistory) closeOfferSlotPicker();
    };

    window.clearOfferSlotProduct = function(slotIndex) {
        delete selectedSlots[slotIndex];
        renderSlotCard(slotIndex);
        syncFormState();
        syncShareLinkUI(true);
    };

    window.resetAllOfferSlots = function() {
        (CFG.slots || []).forEach(slot => {
            delete selectedSlots[slot.index];
            renderSlotCard(slot.index);
        });
        syncFormState();
        syncShareLinkUI(true);
        const banner = document.getElementById('offerSharedLoadedBanner');
        if (banner) banner.style.display = 'none';
    };

    window.setOfferSlotBottle = function(slotIndex, bottleType) {
        if (selectedSlots[slotIndex]) {
            selectedSlots[slotIndex].bottleType = bottleType;
            renderSlotCard(slotIndex);
            syncFormState();
            syncShareLinkUI(true);
        }
    };

    function renderSlotCard(slotIndex) {
        const card = document.getElementById(`offerSlotCard_${slotIndex}`);
        const body = document.getElementById(`offerSlotBody_${slotIndex}`);
        const chosen = selectedSlots[slotIndex] || null;

        if (card) card.classList.toggle('is-filled', !!chosen);

        const collageTile = document.getElementById(`offerCollageSlot_${CFG.id}_${slotIndex}`);
        if (collageTile) {
            collageTile.classList.toggle('is-filled', !!chosen);
            if (!chosen) {
                const defSize = collageTile.dataset.defaultSize || 'PICK';
                const defLabel = collageTile.dataset.defaultLabel || UI.pickBtn;
                collageTile.title = defLabel;
                collageTile.innerHTML = `<span style="font-size:1.3rem; line-height:1;">＋</span><span>${esc(defSize)}</span>`;
            } else {
                const cp = chosen.product;
                collageTile.title = `${cp.name} (${UI.change})`;
                collageTile.innerHTML = `
                    ${cp.image ? `<img src="${esc(cp.image)}" alt="${esc(cp.name)}">` : '<span style="font-size:1.8rem;">🧴</span>'}
                    <span class="offer-collage-check" aria-hidden="true">✓</span>
                `;
            }
        }

        if (!body) return;
        if (!chosen) {
            body.innerHTML = `<button type="button" class="offer-slot-pick-btn" onclick="openOfferSlotPicker(${slotIndex})">${esc(UI.slotEmptyCta)}</button>`;
            return;
        }

        const p = chosen.product;
        let bottleHtml = '';
        if (p.bottle_option === 'both') {
            bottleHtml = `
                <div class="cart-bottle-switcher" style="margin-top:4px;">
                    <button type="button" class="cart-bottle-pill ${chosen.bottleType === 'spray' ? 'is-active' : ''}" onclick="setOfferSlotBottle(${slotIndex}, 'spray')">💨 ${esc(UI.spray)}</button>
                    <button type="button" class="cart-bottle-pill is-roll-on ${chosen.bottleType === 'roll_on' ? 'is-active' : ''}" onclick="setOfferSlotBottle(${slotIndex}, 'roll_on')">🫧 ${esc(UI.rollOn)}</button>
                </div>
            `;
        } else if (p.bottle_option === 'roll_on') {
            bottleHtml = `<div style="margin-top:4px;"><span class="bottle-type-badge is-roll-on">🫧 ${esc(UI.rollOn)}</span></div>`;
        } else {
            bottleHtml = `<div style="margin-top:4px;"><span class="bottle-type-badge is-spray">💨 ${esc(UI.spray)}</span></div>`;
        }

        body.innerHTML = `
            <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
                <div class="offer-fixed-thumb">
                    ${p.image ? `<img src="${esc(p.image)}" alt="${esc(p.name)}">` : '<span>🧴</span>'}
                </div>
                <div style="flex:1; min-width:140px;">
                    <div style="font-size:0.86rem; font-weight:700; color:var(--text-primary); line-height:1.3;">${esc(p.name)}</div>
                    ${bottleHtml}
                </div>
                <div style="display:flex; gap:6px; align-items:center;">
                    <button type="button" class="btn btn-outline btn-sm" style="padding:4px 9px; font-size:0.74rem;" onclick="openOfferSlotPicker(${slotIndex})">${esc(UI.change)}</button>
                    <button type="button" class="btn btn-sm" style="padding:4px 8px; font-size:0.74rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);" onclick="clearOfferSlotProduct(${slotIndex})" aria-label="Remove">&times;</button>
                </div>
            </div>
        `;
    }

    function syncFormState() {
        const slots = CFG.slots || [];
        const hiddenWrap = document.getElementById('offerHiddenInputs');
        const submitBtn = document.getElementById('offerSubmitBtn');
        if (hiddenWrap) hiddenWrap.innerHTML = '';

        let missing = 0;
        slots.forEach(slot => {
            const picked = selectedSlots[slot.index];
            if (!picked) {
                missing++;
            } else if (hiddenWrap) {
                const i1 = document.createElement('input');
                i1.type = 'hidden';
                i1.name = `slot_products[${slot.index}]`;
                i1.value = String(picked.product.id);
                hiddenWrap.appendChild(i1);

                const i2 = document.createElement('input');
                i2.type = 'hidden';
                i2.name = `slot_bottle_types[${slot.index}]`;
                i2.value = picked.bottleType || 'spray';
                hiddenWrap.appendChild(i2);
            }
        });

        if (submitBtn) {
            if (missing > 0) {
                submitBtn.textContent = UI.selectRemaining.replace('__N__', String(missing));
            } else {
                submitBtn.textContent = `🛒 ${UI.orderNow} — ৳${Math.round(CFG.price).toLocaleString('en-US')}`;
            }
        }
    }

    window.copyCurrentOfferShareLink = function(btn) {
        const url = buildLiveShareUrl();
        const finish = () => {
            if (btn) {
                const orig = btn.innerHTML;
                btn.textContent = '✓ ' + UI.copied;
                setTimeout(() => { btn.innerHTML = orig; }, 2000);
            }
            if (typeof showToast === 'function') showToast(UI.copied, 'success');
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(url).then(finish).catch(() => {
                const inp = document.getElementById('offerLiveShareUrl');
                if (inp) { inp.select(); document.execCommand('copy'); }
                finish();
            });
        } else {
            const inp = document.getElementById('offerLiveShareUrl');
            if (inp) { inp.select(); document.execCommand('copy'); }
            finish();
        }
    };

    window.orderOfferViaChat = function(channel) {
        const shareUrl = buildLiveShareUrl();
        const lines = [];
        lines.push(`Assalamu Alaikum! I want to order this Special Offer:`);
        lines.push(`Offer: ${CFG.title}`);
        lines.push(`Price: ৳${Math.round(CFG.price)}`);

        const fixedEntries = Object.entries(CFG.fixedDefaults || {});
        if (fixedEntries.length > 0) {
            const fixedText = fixedEntries.map(([pid, meta]) => {
                const bt = (fixedBottles[pid] || meta.default) === 'roll_on' ? 'Roll-on' : 'Spray';
                return `${meta.name} (${bt})`;
            }).join(', ');
            lines.push(`Included: ${fixedText}`);
        }

        const slotEntries = (CFG.slots || []).map(slot => {
            const pick = selectedSlots[slot.index];
            if (!pick || !pick.product) return `${slot.label}: (Not selected yet)`;
            const bt = pick.bottleType === 'roll_on' ? 'Roll-on' : 'Spray';
            return `${slot.label}: ${pick.product.name} (${bt})`;
        });
        if (slotEntries.length > 0) {
            lines.push(`Custom Picks:\n${slotEntries.map(s => '• ' + s).join('\n')}`);
        }

        lines.push(`Link: ${shareUrl}`);
        const message = lines.join('\n');

        try {
            const chatEventId = 'chat_' + channel + '_offer_' + CFG.id + '_' + Date.now() + '_' + Math.floor(Math.random() * 10000);
            const offerCapiId = 'offer_' + CFG.id;
            if (typeof fbq === 'function') {
                fbq('track', 'Contact', {
                    content_name: CFG.title,
                    content_ids: [offerCapiId],
                    contents: [{ id: offerCapiId, quantity: 1, item_price: Number(CFG.price) }],
                    content_type: 'product',
                    value: Number(CFG.price),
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
                    product_id: offerCapiId,
                    product_name: CFG.title,
                    value: Number(CFG.price),
                    quantity: 1
                })
            }).catch(() => {});
        } catch (e) {}

        const waDigits = @json($offerWaDigits ?? '');
        const msgBase = @json($offerMsgBase ?? '');
        if (channel === 'whatsapp' && waDigits) {
            window.open('https://wa.me/' + waDigits + '?text=' + encodeURIComponent(message), '_blank', 'noopener');
        } else if (channel === 'messenger' && msgBase) {
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(message).catch(() => {});
            }
            if (typeof showToast === 'function') showToast(@json(__('messages.combo_details_copied')), 'info');
            window.open(msgBase + (msgBase.includes('?') ? '&' : '?') + 'text=' + encodeURIComponent(message), '_blank', 'noopener');
        }
    };

    window.nativeShareCurrentOffer = function() {
        const url = buildLiveShareUrl();
        if (navigator.share) {
            navigator.share({
                title: CFG.title,
                text: `🔥 ${CFG.title} — ৳${Math.round(CFG.price)}`,
                url: url,
            }).catch(() => {});
        } else {
            copyCurrentOfferShareLink(document.getElementById('offerCopyLinkBtn'));
        }
    };

    // Hydrate any shared custom slots on initial load
    const prefilled = CFG.prefilledSlots || {};
    Object.keys(prefilled).forEach(idxKey => {
        const row = prefilled[idxKey];
        if (row && row.product_id) {
            selectOfferSlotProduct(Number(idxKey), row.product_id, row.bottle_type, true);
        }
    });
    syncFormState();
    syncShareLinkUI(false);

    // Order form AJAX submission
    const form = document.getElementById('singleOfferAddForm');
    if (form) {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const firstEmpty = (CFG.slots || []).find(s => !selectedSlots[s.index]);
            if (firstEmpty) {
                openOfferSlotPicker(firstEmpty.index);
                return;
            }
            syncFormState();

            const btn = document.getElementById('offerSubmitBtn');
            const origText = btn ? btn.textContent : '';
            if (btn) {
                btn.disabled = true;
                btn.textContent = UI.adding;
            }

            const fd = new FormData(form);
            try {
                if (window.getMetaFbc && window.getMetaFbc()) fd.append('fbc', window.getMetaFbc());
                if (window.getMetaFbp && window.getMetaFbp()) fd.append('fbp', window.getMetaFbp());
                if (window.getMetaFbclid && window.getMetaFbclid()) fd.append('fbclid', window.getMetaFbclid());
            } catch (err) {}

            fetch(form.action, {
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
    }

    // Live countdown ticker
    function updateCountdowns() {
        const now = Date.now();
        document.querySelectorAll('[data-offer-countdown]').forEach(bar => {
            const target = Number(bar.dataset.offerCountdown || 0);
            const clock = bar.querySelector('.offer-countdown-clock');
            if (!clock || !target) return;
            const diff = target - now;
            if (diff <= 0) {
                clock.textContent = UI.expired;
                return;
            }
            const d = Math.floor(diff / 86400000);
            const h = Math.floor((diff % 86400000) / 3600000);
            const m = Math.floor((diff % 3600000) / 60000);
            const s = Math.floor((diff % 60000) / 1000);
            const pad = n => String(n).padStart(2, '0');
            clock.textContent = `${d}d : ${pad(h)}h : ${pad(m)}m : ${pad(s)}s`;
        });
    }
    updateCountdowns();
    setInterval(updateCountdowns, 1000);

    document.getElementById('offerSlotPickerModal')?.addEventListener('click', function(e) {
        if (e.target === this) closeOfferSlotPicker();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape') closeOfferSlotPicker();
    });
})();
</script>
@endpush
@endsection
