@extends('layouts.app')

@section('title', __('messages.offers_page_title'))
@section('meta_description', __('messages.offers_page_subtitle'))
@section('canonical', route('offers.index'))

@section('content')
@php
    $categoryNameMap = \App\Models\Category::pluck('name', 'id')->toArray();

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

    $offersClientConfig = [];
    foreach ($offers as $of) {
        $fixedDefs = [];
        foreach ($of->products as $fpItem) {
            $fixedDefs[$fpItem->id] = [
                'option' => $fpItem->resolvedBottleTypeOption(),
                'default' => $fpItem->resolvedDefaultBottleType(),
                'name' => $fpItem->name,
            ];
        }
        $offersClientConfig[$of->id] = [
            'id' => $of->id,
            'slug' => $of->slug,
            'title' => $of->title,
            'price' => (float) $of->offer_price,
            'baseUrl' => route('offers.show', $of->slug),
            'slots' => $of->normalized_blank_slots,
            'fixedDefaults' => $fixedDefs,
        ];
    }

    $offerListBuyWaEnabled = ($settings['buy_via_whatsapp_enabled'] ?? '1') === '1';
    $offerListRawWa = trim((string) ($settings['whatsapp_number'] ?? ($settings['contact_phone'] ?? '')));
    $offerListWaDigits = preg_replace('/[^0-9]/', '', $offerListRawWa);
    if (strlen($offerListWaDigits) === 11 && str_starts_with($offerListWaDigits, '01')) {
        $offerListWaDigits = '88' . $offerListWaDigits;
    }
    $showOfferListWa = $offerListBuyWaEnabled && $offerListWaDigits !== '';

    $offerListBuyMsgEnabled = ($settings['buy_via_messenger_enabled'] ?? '1') === '1';
    $offerListRawMsg = trim((string) ($settings['messenger_username'] ?? ''));
    $showOfferListMsg = $offerListBuyMsgEnabled && $offerListRawMsg !== '';
    $offerListMsgBase = $showOfferListMsg
        ? (preg_match('/^https?:\/\//i', $offerListRawMsg) ? rtrim($offerListRawMsg, '/') : ('https://m.me/' . ltrim($offerListRawMsg, '@/')))
        : '';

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
        'copied' => __('messages.offers_copied'),
        'linkCopied' => __('messages.offers_link_copied'),
        'copyCode' => __('messages.offers_copy_code'),
        'expired' => __('messages.offers_expired'),
    ];
@endphp

{{-- OFFERS HERO --}}
<section class="offers-page-hero">
    <div class="offers-hero-orb offers-hero-orb-1" aria-hidden="true"></div>
    <div class="offers-hero-orb offers-hero-orb-2" aria-hidden="true"></div>
    <div class="container" style="position:relative; z-index:2;">
        <div class="offers-hero-inner">
            <span class="offers-hero-kicker">
                <span class="offers-kicker-dot" aria-hidden="true"></span>
                <span>🔥 {{ __('messages.huge_discounts') }}</span>
            </span>
            <h1 class="offers-hero-title">{{ __('messages.offers_page_title') }}</h1>
            <div class="offers-hero-accent-line" aria-hidden="true"></div>
            <p class="offers-hero-sub">{{ __('messages.offers_page_subtitle') }}</p>
            <div class="offers-anchor-pills">
                <a href="#special-offers" class="offers-anchor-pill is-primary-pill">
                    <span>🎁 {{ __('messages.offers_active_deals_tab') }}</span>
                    <span class="offers-pill-count">{{ $offers->count() }}</span>
                </a>
                <a href="#promo-codes" class="offers-anchor-pill">
                    <span>🎟️ {{ __('messages.offers_promo_codes_tab') }}</span>
                    <span class="offers-pill-count">{{ $coupons->count() }}</span>
                </a>
            </div>
            <div class="offers-trust-strip">
                <span>✓ {{ __('messages.cash_on_delivery') }}</span>
                <span class="offers-trust-sep" aria-hidden="true">•</span>
                <span>✓ {{ __('messages.bottle_type_spray') }} &amp; {{ __('messages.bottle_type_roll_on') }}</span>
                <span class="offers-trust-sep" aria-hidden="true">•</span>
                <span>✓ {{ app()->getLocale() === 'bn' ? 'সারা বাংলাদেশে হোম ডেলিভারি' : 'Nationwide Home Delivery' }}</span>
            </div>
        </div>
    </div>
</section>

{{-- SECTION 1: SPECIAL OFFERS --}}
<section class="section offers-anchor-section" id="special-offers" style="padding-top: 38px; padding-bottom: 42px;">
    <div class="container">
        <div class="offers-section-head">
            <div style="display:flex; align-items:center; gap:12px;">
                <span class="offers-section-icon">🎁</span>
                <div>
                    <h2 style="margin:0; font-size:clamp(1.3rem, 3vw, 1.75rem); font-weight:900; color:var(--text-primary); line-height:1.3;">
                        {{ __('messages.offers_active_deals_tab') }}
                    </h2>
                </div>
            </div>
            @if($offers->count() > 0)
                <span class="offers-section-badge">{{ $offers->count() }} {{ app()->getLocale() === 'bn' ? 'টি লাইভ ডিল' : 'Live Deals' }}</span>
            @endif
        </div>

        @if($offers->isEmpty())
            <div style="padding:40px 20px; text-align:center; border-radius:16px; background:var(--bg-card); border:1px solid var(--border-color);">
                <div style="font-size:2.8rem; margin-bottom:10px;">✨</div>
                <p style="color:var(--text-secondary); max-width:520px; margin:0 auto 18px;">
                    {{ __('messages.offers_no_active_deals') }}
                </p>
                <div style="display:flex; gap:10px; justify-content:center; flex-wrap:wrap;">
                    <a href="{{ route('shop') }}" class="btn btn-primary">{{ __('messages.explore_shop') }}</a>
                    @if(($settings['custom_combo_enabled'] ?? '1') === '1')
                        <a href="{{ route('custom-combo.index') }}" class="btn btn-outline">{{ __('messages.customise_combo') }}</a>
                    @endif
                </div>
            </div>
        @else
            <div class="offers-grid {{ $offers->count() === 1 ? 'is-single' : '' }}">
                @foreach($offers as $offer)
                    @php
                        $slots = $offer->normalized_blank_slots;
                        $slotCount = count($slots);
                        $origPrice = $offer->effective_original_price;
                        $saveAmt = ($origPrice !== null && $origPrice > (float) $offer->offer_price)
                            ? ($origPrice - (float) $offer->offer_price)
                            : 0;
                        $discPct = $offer->discount_percent;
                        $deliveryFee = $offer->delivery_charge !== null ? (float) $offer->delivery_charge : $globalDelivery;
                    @endphp
                    <article class="offer-card" data-offer-card="{{ $offer->id }}">
                        {{-- MEDIA / COLLAGE HEADER --}}
                        <div class="offer-card-media">
                            @if($offer->image)
                                <a href="{{ route('offers.show', $offer->slug) }}" style="display:block; width:100%;">
                                    <img src="{{ asset('uploads/' . $offer->image) }}" alt="{{ $offer->title }}" class="offer-banner-img" loading="lazy">
                                </a>
                            @elseif($offer->product_image)
                                <a href="{{ route('offers.show', $offer->slug) }}" style="display:block; width:100%;">
                                    <img src="{{ asset('uploads/' . $offer->product_image) }}" alt="{{ $offer->title }}" class="offer-banner-img" loading="lazy">
                                </a>
                            @else
                                <div class="offer-collage-grid">
                                    @foreach($offer->products->take(4) as $fp)
                                        <a href="{{ route('product.show', $fp->slug) }}" class="offer-collage-tile" title="{{ $fp->name }}">
                                            @if($fp->image)
                                                <img src="{{ asset('uploads/' . $fp->image) }}" alt="{{ $fp->name }}" loading="lazy">
                                            @else
                                                <span style="font-size:1.8rem;">🧴</span>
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
                                                onclick="openOfferSlotPicker({{ $offer->id }}, {{ $blankSlotPreview['index'] }})">
                                            <span style="font-size:1.3rem; line-height:1;">＋</span>
                                            <span>{{ $tileDefaultSize }}</span>
                                        </button>
                                    @endforeach
                                </div>
                            @endif

                            <div class="offer-badges-overlay">
                                <div style="display:flex; gap:6px; flex-wrap:wrap;">
                                    @if($offer->badge_text)
                                        <span class="offer-pill offer-pill-hot">{{ $offer->badge_text }}</span>
                                    @endif
                                    @if($discPct > 0)
                                        <span class="offer-pill offer-pill-save">-{{ $discPct }}% {{ __('messages.off') }}</span>
                                    @endif
                                </div>
                                <div>
                                    @if($deliveryFee <= 0)
                                        <span class="offer-pill offer-pill-free" style="background:rgba(16,185,129,0.92); color:#022c22;">🚚 {{ __('messages.free_delivery') }}</span>
                                    @else
                                        <span class="offer-pill" style="background:rgba(15,23,42,0.82); color:#f8fafc;">🚚 ৳{{ number_format($deliveryFee, 0) }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- LIVE EXPIRY COUNTDOWN --}}
                        @if($offer->expires_at)
                            <div class="offer-countdown-bar" data-offer-countdown="{{ $offer->expires_at->getTimestampMs() }}">
                                <span>⏰ {{ __('messages.offers_ends_in') }}</span>
                                <span class="offer-countdown-clock">--d : --h : --m : --s</span>
                            </div>
                        @endif

                        {{-- OFFER CARD BODY & ORDER FORM --}}
                        <form action="{{ route('cart.add-offer') }}" method="POST" class="offer-card-body offer-add-form" data-offer-id="{{ $offer->id }}">
                            @csrf
                            <input type="hidden" name="offer_id" value="{{ $offer->id }}">
                            <input type="hidden" name="quantity" value="1">
                            <div class="offer-hidden-slot-inputs" id="offerHiddenInputs_{{ $offer->id }}"></div>

                            <div>
                                <h3 style="margin:0 0 8px; font-size:1.22rem; font-weight:800; color:var(--text-primary); line-height:1.35;">
                                    <a href="{{ route('offers.show', $offer->slug) }}" style="color:inherit; text-decoration:none;">{{ $offer->title }}</a>
                                </h3>
                                @if($offer->description)
                                    @php $isLongDesc = mb_strlen(trim((string) $offer->description)) > 170; @endphp
                                    <div class="offer-desc-wrap">
                                        <p class="offer-desc-text {{ $isLongDesc ? 'is-clamped' : '' }}" id="offerDesc_{{ $offer->id }}">{!! nl2br(e(trim((string) $offer->description))) !!}</p>
                                        @if($isLongDesc)
                                            <button type="button"
                                                    class="offer-desc-toggle"
                                                    data-more="{{ app()->getLocale() === 'bn' ? 'আরও দেখুন ▾' : 'Read more ▾' }}"
                                                    data-less="{{ app()->getLocale() === 'bn' ? 'কম দেখুন ▴' : 'Show less ▴' }}"
                                                    onclick="toggleOfferDesc({{ $offer->id }}, this)">
                                                {{ app()->getLocale() === 'bn' ? 'আরও দেখুন ▾' : 'Read more ▾' }}
                                            </button>
                                        @endif
                                    </div>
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
                                            $fpDefBottle = $fp->resolvedDefaultBottleType();
                                        @endphp
                                        <div class="offer-fixed-item">
                                            <a href="{{ route('product.show', $fp->slug) }}" class="offer-fixed-thumb">
                                                @if($fp->image)
                                                    <img src="{{ asset('uploads/' . $fp->image) }}" alt="{{ $fp->name }}" loading="lazy">
                                                @else
                                                    <span>🧴</span>
                                                @endif
                                            </a>
                                            <div style="flex:1; min-width:0;">
                                                <a href="{{ route('product.show', $fp->slug) }}" style="display:block; font-size:0.86rem; font-weight:700; color:var(--text-primary); line-height:1.3;">
                                                    {{ $fp->name }}
                                                </a>
                                                <div style="display:flex; align-items:center; gap:6px; flex-wrap:wrap; margin-top:4px;">
                                                    @if($fp->ml_label)
                                                        <span class="offer-slot-rule-chip">{{ $fp->ml_label }}</span>
                                                    @endif
                                                    <span style="font-size:0.74rem; color:var(--text-muted); font-weight:700;">×{{ $fpQty }}</span>
                                                    @if($fpBottleOpt === 'both')
                                                        <input type="hidden" name="fixed_bottle_types[{{ $fp->id }}]" id="fixedBottleInput_{{ $offer->id }}_{{ $fp->id }}" value="{{ $fpDefBottle }}">
                                                        <div class="cart-bottle-switcher" style="margin-top:0;">
                                                            <button type="button" class="cart-bottle-pill {{ $fpDefBottle === 'spray' ? 'is-active' : '' }}" onclick="setOfferFixedBottle({{ $offer->id }}, {{ $fp->id }}, 'spray', this)">💨 {{ __('messages.bottle_type_spray') }}</button>
                                                            <button type="button" class="cart-bottle-pill is-roll-on {{ $fpDefBottle === 'roll_on' ? 'is-active' : '' }}" onclick="setOfferFixedBottle({{ $offer->id }}, {{ $fp->id }}, 'roll_on', this)">🫧 {{ __('messages.bottle_type_roll_on') }}</button>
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

                            {{-- INTERACTIVE CUSTOM BLANK PRODUCT SLOTS --}}
                            @if($slotCount > 0)
                                <div class="offer-items-block">
                                    <div class="offer-block-heading">🧩 {{ __('messages.offers_custom_slots_title') }} ({{ $slotCount }})</div>
                                    @foreach($slots as $slot)
                                        @php
                                            $slotIdx = $slot['index'];
                                            $slotCatName = !empty($slot['allowed_category_id']) ? ($categoryNameMap[$slot['allowed_category_id']] ?? null) : null;
                                        @endphp
                                        <div class="offer-slot-card" id="offerSlotCard_{{ $offer->id }}_{{ $slotIdx }}" data-offer-id="{{ $offer->id }}" data-slot-index="{{ $slotIdx }}">
                                            <div class="offer-slot-header" style="cursor:pointer;" onclick="openOfferSlotPicker({{ $offer->id }}, {{ $slotIdx }})">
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
                                            <div id="offerSlotBody_{{ $offer->id }}_{{ $slotIdx }}">
                                                <button type="button" class="offer-slot-pick-btn" onclick="openOfferSlotPicker({{ $offer->id }}, {{ $slotIdx }})">
                                                    {{ __('messages.offers_slot_empty_cta') }}
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            @endif

                            {{-- PRICE & ORDER BUTTON --}}
                            <div class="offer-card-footer">
                                <div class="offer-price-row">
                                    <div style="display:flex; align-items:baseline; gap:8px; flex-wrap:wrap;">
                                        <span style="font-size:1.55rem; font-weight:900; color:var(--accent-primary);">৳{{ number_format((float) $offer->offer_price, 0) }}</span>
                                        @if($origPrice)
                                            <span style="font-size:0.95rem; color:var(--text-muted); text-decoration:line-through;">৳{{ number_format($origPrice, 0) }}</span>
                                        @endif
                                        @if($saveAmt > 0)
                                            <span style="font-size:0.74rem; font-weight:800; padding:2px 8px; border-radius:999px; background:rgba(16,185,129,0.16); color:#10b981;">
                                                {{ __('messages.offers_save_amount', ['amount' => number_format($saveAmt, 0)]) }}
                                            </span>
                                        @endif
                                    </div>
                                    <span style="font-size:0.78rem; font-weight:700; color:{{ $deliveryFee <= 0 ? '#10b981' : 'var(--text-secondary)' }};">
                                        {{ $deliveryFee <= 0 ? '🚚 ' . __('messages.free_delivery') : '🚚 ' . __('messages.shipping') . ': ৳' . number_format($deliveryFee, 0) }}
                                    </span>
                                </div>

                                <button type="submit"
                                        id="offerSubmitBtn_{{ $offer->id }}"
                                        class="btn btn-primary btn-block"
                                        style="padding:13px 18px; font-weight:800; font-size:0.95rem;">
                                    @if($slotCount > 0)
                                        {{ __('messages.offers_select_remaining_slots', ['count' => $slotCount]) }}
                                    @else
                                        🛒 {{ __('messages.offers_order_now') }} — ৳{{ number_format((float) $offer->offer_price, 0) }}
                                    @endif
                                </button>

                                @if($showOfferListWa || $showOfferListMsg)
                                    <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:8px;">
                                        @if($showOfferListWa)
                                            <button type="button" onclick="orderOfferCardViaChat({{ $offer->id }}, 'whatsapp')" class="btn btn-sm btn-chat-wa" style="flex:1; min-width:130px; padding:8px 10px; font-size:0.78rem; justify-content:center;">
                                                🟢 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_whatsapp') : ($settings['buy_via_whatsapp_label'] ?? __('messages.buy_via_whatsapp')) }}
                                            </button>
                                        @endif
                                        @if($showOfferListMsg)
                                            <button type="button" onclick="orderOfferCardViaChat({{ $offer->id }}, 'messenger')" class="btn btn-sm btn-chat-msg" style="flex:1; min-width:130px; padding:8px 10px; font-size:0.78rem; justify-content:center;">
                                                🔵 {{ app()->getLocale() === 'bn' ? __('messages.buy_via_messenger') : ($settings['buy_via_messenger_label'] ?? __('messages.buy_via_messenger')) }}
                                            </button>
                                        @endif
                                    </div>
                                @endif

                                <div class="offer-card-share-row">
                                    <a href="{{ route('offers.show', $offer->slug) }}"
                                       id="offerViewLink_{{ $offer->id }}"
                                       class="btn btn-outline btn-sm"
                                       style="flex:1; font-size:0.78rem; font-weight:700; padding:7px 10px; justify-content:center;">
                                        👁️ {{ __('messages.offers_view_details') }}
                                    </a>
                                    <button type="button"
                                            class="btn btn-outline btn-sm"
                                            style="flex:1; font-size:0.78rem; font-weight:700; padding:7px 10px; justify-content:center;"
                                            onclick="copyOfferCardShareLink({{ $offer->id }}, this)">
                                        🔗 {{ $slotCount > 0 ? __('messages.offers_share_custom_link') : __('messages.offers_share_link') }}
                                    </button>
                                </div>
                            </div>
                        </form>
                    </article>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- SECTION 2: ALL ACTIVE PROMO CODES --}}
<section class="section offers-anchor-section" id="promo-codes" style="padding-top: 34px; padding-bottom: 58px; background: var(--bg-secondary); border-top: 1px solid var(--border-color);">
    <div class="container">
        <div style="margin-bottom:22px;">
            <h2 style="margin:0 0 6px; font-size:clamp(1.3rem, 3vw, 1.75rem); font-weight:900; color:var(--text-primary);">
                🎟️ {{ __('messages.offers_promo_section_title') }}
            </h2>
            <p style="margin:0; font-size:0.9rem; color:var(--text-secondary);">
                {{ __('messages.offers_promo_section_sub') }}
            </p>
        </div>

        @if($coupons->isEmpty())
            <div style="padding:36px 20px; text-align:center; border-radius:14px; background:var(--bg-card); border:1px dashed var(--border-color);">
                <div style="font-size:2.3rem; margin-bottom:8px;">🎟️</div>
                <p style="color:var(--text-secondary); margin:0;">{{ __('messages.offers_no_promo_codes') }}</p>
            </div>
        @else
            <div class="promo-tickets-grid">
                @foreach($coupons as $coupon)
                    @php
                        $discLabel = $coupon->type === 'percent'
                            ? (rtrim(rtrim(number_format((float) $coupon->value, 2), '0'), '.') . '% ' . __('messages.off'))
                            : ('৳' . number_format((float) $coupon->value, 0) . ' ' . __('messages.off'));
                        $isMaxedOut = $coupon->usage_limit !== null && (int) $coupon->used_count >= (int) $coupon->usage_limit;
                        $usesLeft = ($coupon->usage_limit !== null && !$isMaxedOut)
                            ? max(0, (int) $coupon->usage_limit - (int) $coupon->used_count)
                            : null;
                    @endphp
                    <div class="promo-ticket-card" style="{{ $isMaxedOut ? 'opacity:0.72;' : '' }}">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:8px;">
                            <div>
                                <div class="promo-ticket-discount">{{ $discLabel }}</div>
                                <div style="font-size:0.78rem; color:var(--text-secondary); margin-top:4px; display:flex; flex-wrap:wrap; gap:6px;">
                                    @if($coupon->min_order_amount && (float) $coupon->min_order_amount > 0)
                                        <span>• {{ __('messages.offers_min_order', ['amount' => number_format((float) $coupon->min_order_amount, 0)]) }}</span>
                                    @endif
                                    @if($coupon->type === 'percent' && $coupon->max_discount && (float) $coupon->max_discount > 0)
                                        <span>• {{ __('messages.offers_max_discount', ['amount' => number_format((float) $coupon->max_discount, 0)]) }}</span>
                                    @endif
                                    @if($isMaxedOut)
                                        <span style="color:#f59e0b; font-weight:700;">• 🔒 {{ __('messages.offers_limit_reached') }} ({{ $coupon->used_count }}/{{ $coupon->usage_limit }})</span>
                                    @elseif($usesLeft !== null)
                                        <span style="color:#10b981; font-weight:700;">• ⚡ {{ __('messages.offers_uses_left', ['count' => $usesLeft]) }}</span>
                                    @endif
                                </div>
                            </div>
                            <span style="font-size:1.35rem;">🎟️</span>
                        </div>

                        <div class="promo-ticket-code-box">
                            <span class="promo-ticket-code">{{ $coupon->code }}</span>
                            @if($isMaxedOut)
                                <span style="font-size:0.72rem; font-weight:700; padding:4px 9px; border-radius:999px; background:rgba(245,158,11,0.16); color:#f59e0b; border:1px solid rgba(245,158,11,0.35);">
                                    🔒 {{ __('messages.offers_limit_reached') }}
                                </span>
                            @else
                                <button type="button" class="btn btn-outline btn-sm" style="padding:5px 11px; font-size:0.76rem; font-weight:700;" onclick="copyOfferPromoCode('{{ $coupon->code }}', this)">
                                    📋 {{ __('messages.offers_copy_code') }}
                                </button>
                            @endif
                        </div>

                        <div style="display:flex; justify-content:space-between; align-items:center; gap:8px; flex-wrap:wrap; margin-top:auto;">
                            <div style="font-size:0.74rem; color:var(--text-muted);">
                                @if($coupon->expires_at)
                                    ⏳ {{ __('messages.offers_valid_until', ['date' => $coupon->expires_at->format('M d, Y')]) }}
                                @else
                                    ✨ {{ __('messages.cash_on_delivery') }}
                                @endif
                            </div>
                            @if($isMaxedOut)
                                <button type="button" disabled class="btn btn-outline btn-sm" style="padding:6px 12px; font-size:0.76rem; opacity:0.5; cursor:not-allowed;">
                                    {{ __('messages.offers_limit_reached') }}
                                </button>
                            @else
                                <button type="button" class="btn btn-primary btn-sm" style="padding:6px 12px; font-size:0.78rem; font-weight:700;" onclick="applyOfferPromoCode('{{ $coupon->code }}', this)">
                                    ✓ {{ __('messages.offers_apply_code') }}
                                </button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</section>

{{-- CUSTOM BLANK SLOT PRODUCT PICKER MODAL --}}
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

@push('scripts')
<script>
(function() {
    const PICKER_CATALOG = @json($pickerCatalog);
    const OFFERS_CFG = @json($offersClientConfig);
    const UI = @json($offerUiStrings);

    // State: selectedSlots[offerId][slotIndex] = { product, bottleType }
    const selectedSlots = {};
    let modalOfferId = null;
    let modalSlotIdx = null;
    let modalGenderFilter = 'all';

    function esc(str) {
        const d = document.createElement('div');
        d.textContent = str == null ? '' : String(str);
        return d.innerHTML;
    }

    function productMatchesSlot(prod, slot) {
        if (!prod) return false;
        if (slot.allowed_category_id && Number(prod.category_id) !== Number(slot.allowed_category_id)) {
            return false;
        }
        if (slot.allowed_bottle_size) {
            const want = String(slot.allowed_bottle_size).toLowerCase();
            if (want === 'combo') {
                const isCombo = prod.bottle_size === 'combo' || prod.name.toLowerCase().includes('combo');
                if (!isCombo) return false;
            } else if (prod.bottle_size !== want && prod.ml_string !== want) {
                return false;
            }
        }
        if (slot.max_price !== null && slot.max_price !== undefined && Number(prod.price) > Number(slot.max_price)) {
            return false;
        }
        return true;
    }

    window.toggleOfferDesc = function(offerId, btn) {
        const el = document.getElementById(`offerDesc_${offerId}`);
        if (!el) return;
        const expanded = !el.classList.toggle('is-clamped');
        if (btn) {
            btn.textContent = expanded ? (btn.dataset.less || 'Show less ▴') : (btn.dataset.more || 'Read more ▾');
        }
    };

    function buildOfferCardShareUrl(offerId) {
        const cfg = OFFERS_CFG[offerId];
        if (!cfg) return window.location.href;
        const params = new URLSearchParams();

        const slots = cfg.slots || [];
        let hasSlots = false;
        if (slots.length > 0) {
            const tokens = slots.map(slot => {
                const pick = selectedSlots[offerId]?.[slot.index];
                if (!pick || !pick.product) return '';
                hasSlots = true;
                return `${pick.product.id}:${pick.bottleType === 'roll_on' ? 'r' : 's'}`;
            });
            if (hasSlots) params.set('s', tokens.join(','));
        }

        const fbPairs = [];
        Object.keys(cfg.fixedDefaults || {}).forEach(pid => {
            const meta = cfg.fixedDefaults[pid];
            const inp = document.getElementById(`fixedBottleInput_${offerId}_${pid}`);
            const cur = inp ? inp.value : meta.default;
            if (meta.option === 'both' && cur && cur !== meta.default) {
                fbPairs.push(`${pid}:${cur === 'roll_on' ? 'r' : 's'}`);
            }
        });
        if (fbPairs.length > 0) params.set('fb', fbPairs.join(','));

        const qs = params.toString();
        return qs ? `${cfg.baseUrl}?${qs}` : cfg.baseUrl;
    }

    window.orderOfferCardViaChat = function(offerId, channel) {
        const cfg = OFFERS_CFG[offerId];
        if (!cfg) return;
        const shareUrl = buildOfferCardShareUrl(offerId);
        const lines = [
            'Assalamu Alaikum! I want to order this Special Offer:',
            `Offer: ${cfg.title}`,
            `Price: ৳${Math.round(cfg.price)}`,
        ];

        const fixedEntries = Object.entries(cfg.fixedDefaults || {});
        if (fixedEntries.length > 0) {
            const fixedText = fixedEntries.map(([pid, meta]) => {
                const inp = document.getElementById(`fixedBottleInput_${offerId}_${pid}`);
                const cur = inp ? inp.value : meta.default;
                const bt = cur === 'roll_on' ? 'Roll-on' : 'Spray';
                return `${meta.name} (${bt})`;
            }).join(', ');
            lines.push(`Included: ${fixedText}`);
        }

        const slotEntries = (cfg.slots || []).map(slot => {
            const pick = selectedSlots[offerId]?.[slot.index];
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
            const chatEventId = 'chat_' + channel + '_offer_' + offerId + '_' + Date.now() + '_' + Math.floor(Math.random() * 10000);
            const offerCapiId = 'offer_' + offerId;
            if (typeof fbq === 'function') {
                fbq('track', 'Contact', {
                    content_name: cfg.title,
                    content_ids: [offerCapiId],
                    contents: [{ id: offerCapiId, quantity: 1, item_price: Number(cfg.price) }],
                    content_type: 'product',
                    value: Number(cfg.price),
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
                    product_name: cfg.title,
                    value: Number(cfg.price),
                    quantity: 1
                })
            }).catch(() => {});
        } catch (e) {}

        const waDigits = @json($offerListWaDigits ?? '');
        const msgBase = @json($offerListMsgBase ?? '');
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

    window.copyOfferCardShareLink = function(offerId, btn) {
        const url = buildOfferCardShareUrl(offerId);
        const viewAnchor = document.getElementById(`offerViewLink_${offerId}`);
        if (viewAnchor) viewAnchor.href = url;

        const done = () => {
            if (btn) {
                const orig = btn.innerHTML;
                btn.textContent = '✓ ' + UI.linkCopied;
                setTimeout(() => { btn.innerHTML = orig; }, 2000);
            }
            if (typeof showToast === 'function') showToast(UI.linkCopied, 'success');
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

    window.setOfferFixedBottle = function(offerId, productId, type, btn) {
        const inp = document.getElementById(`fixedBottleInput_${offerId}_${productId}`);
        if (inp) inp.value = type;
        const wrap = btn?.closest('.cart-bottle-switcher');
        if (wrap) {
            wrap.querySelectorAll('.cart-bottle-pill').forEach(b => b.classList.remove('is-active'));
            btn.classList.add('is-active');
        }
        const viewAnchor = document.getElementById(`offerViewLink_${offerId}`);
        if (viewAnchor) viewAnchor.href = buildOfferCardShareUrl(offerId);
    };

    window.openOfferSlotPicker = function(offerId, slotIndex) {
        const cfg = OFFERS_CFG[offerId];
        if (!cfg || !cfg.slots || !cfg.slots[slotIndex]) return;

        modalOfferId = offerId;
        modalSlotIdx = slotIndex;
        modalGenderFilter = 'all';

        const slot = cfg.slots[slotIndex];
        const titleEl = document.getElementById('offerPickerTitle');
        const subEl = document.getElementById('offerPickerSub');
        const searchEl = document.getElementById('offerPickerSearch');

        if (titleEl) titleEl.textContent = slot.label || UI.pickBtn;
        const hints = [];
        if (slot.allowed_bottle_size) hints.push(slot.allowed_bottle_size.toUpperCase());
        if (slot.max_price !== null && slot.max_price !== undefined) hints.push('≤ ৳' + Math.round(slot.max_price));
        if (subEl) subEl.textContent = hints.length ? hints.join(' · ') : cfg.title;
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
        if (!grid || modalOfferId === null || modalSlotIdx === null) return;

        const cfg = OFFERS_CFG[modalOfferId];
        const slot = cfg?.slots?.[modalSlotIdx];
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
            btn.onclick = () => selectOfferSlotProduct(modalOfferId, modalSlotIdx, p.id);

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

    window.selectOfferSlotProduct = function(offerId, slotIndex, productId) {
        const prod = PICKER_CATALOG.find(p => Number(p.id) === Number(productId));
        if (!prod) return;

        if (!selectedSlots[offerId]) selectedSlots[offerId] = {};
        selectedSlots[offerId][slotIndex] = {
            product: prod,
            bottleType: prod.bottle_option === 'roll_on' ? 'roll_on' : (prod.bottle_option === 'both' ? (prod.default_bottle || 'spray') : 'spray'),
        };

        renderSlotCard(offerId, slotIndex);
        syncOfferFormState(offerId);
        closeOfferSlotPicker();
    };

    window.clearOfferSlotProduct = function(offerId, slotIndex) {
        if (selectedSlots[offerId]) {
            delete selectedSlots[offerId][slotIndex];
        }
        renderSlotCard(offerId, slotIndex);
        syncOfferFormState(offerId);
    };

    window.setOfferSlotBottle = function(offerId, slotIndex, bottleType) {
        if (selectedSlots[offerId] && selectedSlots[offerId][slotIndex]) {
            selectedSlots[offerId][slotIndex].bottleType = bottleType;
            renderSlotCard(offerId, slotIndex);
            syncOfferFormState(offerId);
        }
    };

    function renderSlotCard(offerId, slotIndex) {
        const card = document.getElementById(`offerSlotCard_${offerId}_${slotIndex}`);
        const body = document.getElementById(`offerSlotBody_${offerId}_${slotIndex}`);
        if (!card || !body) return;

        const chosen = selectedSlots[offerId]?.[slotIndex] || null;
        card.classList.toggle('is-filled', !!chosen);

        // Sync clickable collage preview tile at top of offer card
        const collageTile = document.getElementById(`offerCollageSlot_${offerId}_${slotIndex}`);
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

        if (!chosen) {
            body.innerHTML = `<button type="button" class="offer-slot-pick-btn" onclick="openOfferSlotPicker(${offerId}, ${slotIndex})">${esc(UI.slotEmptyCta)}</button>`;
            return;
        }

        const p = chosen.product;
        let bottleHtml = '';
        if (p.bottle_option === 'both') {
            bottleHtml = `
                <div class="cart-bottle-switcher" style="margin-top:4px;">
                    <button type="button" class="cart-bottle-pill ${chosen.bottleType === 'spray' ? 'is-active' : ''}" onclick="setOfferSlotBottle(${offerId}, ${slotIndex}, 'spray')">💨 ${esc(UI.spray)}</button>
                    <button type="button" class="cart-bottle-pill is-roll-on ${chosen.bottleType === 'roll_on' ? 'is-active' : ''}" onclick="setOfferSlotBottle(${offerId}, ${slotIndex}, 'roll_on')">🫧 ${esc(UI.rollOn)}</button>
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
                    <button type="button" class="btn btn-outline btn-sm" style="padding:4px 9px; font-size:0.74rem;" onclick="openOfferSlotPicker(${offerId}, ${slotIndex})">${esc(UI.change)}</button>
                    <button type="button" class="btn btn-sm" style="padding:4px 8px; font-size:0.74rem; background:rgba(239,68,68,0.14); color:#ef4444; border:1px solid rgba(239,68,68,0.3);" onclick="clearOfferSlotProduct(${offerId}, ${slotIndex})" aria-label="Remove">&times;</button>
                </div>
            </div>
        `;
    }

    function syncOfferFormState(offerId) {
        const cfg = OFFERS_CFG[offerId];
        if (!cfg) return;
        const slots = cfg.slots || [];
        const hiddenWrap = document.getElementById(`offerHiddenInputs_${offerId}`);
        const submitBtn = document.getElementById(`offerSubmitBtn_${offerId}`);

        if (hiddenWrap) hiddenWrap.innerHTML = '';

        let missing = 0;
        slots.forEach(slot => {
            const picked = selectedSlots[offerId]?.[slot.index];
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
                submitBtn.textContent = `🛒 ${UI.orderNow} — ৳${Math.round(cfg.price).toLocaleString('en-US')}`;
            }
        }
        const viewAnchor = document.getElementById(`offerViewLink_${offerId}`);
        if (viewAnchor) viewAnchor.href = buildOfferCardShareUrl(offerId);
    }

    // Offer form AJAX submission (opens Quick Checkout Sidebar + tracks Meta Pixel & GA4)
    document.querySelectorAll('.offer-add-form').forEach(form => {
        form.addEventListener('submit', function(e) {
            e.preventDefault();
            const offerId = Number(form.dataset.offerId);
            const cfg = OFFERS_CFG[offerId];
            if (!cfg) return;

            // If any blank slot is empty, guide the user by opening the first empty slot's picker directly!
            const firstEmpty = (cfg.slots || []).find(s => !selectedSlots[offerId]?.[s.index]);
            if (firstEmpty) {
                openOfferSlotPicker(offerId, firstEmpty.index);
                return;
            }

            syncOfferFormState(offerId);

            const btn = document.getElementById(`offerSubmitBtn_${offerId}`);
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
                    if (typeof showToast === 'function') {
                        showToast(data.message || 'Could not add offer.', 'error');
                    } else {
                        alert(data.message || 'Could not add offer.');
                    }
                }
            })
            .catch(() => {
                alert('Network error. Please try again.');
            })
            .finally(() => {
                if (btn) {
                    btn.disabled = false;
                    btn.textContent = origText;
                }
            });
        });
    });

    // Promo Code Copy & Apply helpers
    window.copyOfferPromoCode = function(code, btn) {
        try { sessionStorage.setItem('nawarika_saved_promo', code); } catch (e) {}
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(code).catch(() => {});
        }
        if (btn) {
            const orig = btn.innerHTML;
            btn.textContent = '✓ ' + UI.copied;
            setTimeout(() => { btn.innerHTML = orig; }, 2000);
        }
        if (typeof showToast === 'function') {
            showToast(`${code} — ${UI.copied}`, 'success');
        }
    };

    window.applyOfferPromoCode = function(code, btn) {
        try { sessionStorage.setItem('nawarika_saved_promo', code); } catch (e) {}
        if (btn) btn.disabled = true;

        fetch('{{ route("cart.coupon.apply") }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: JSON.stringify({ code })
        })
        .then(r => r.json().then(d => ({ ok: r.ok, data: d })))
        .then(({ ok, data }) => {
            if (ok && data.success) {
                if (typeof showToast === 'function') showToast(data.message || `${code} applied!`, 'success');
                if (typeof openCheckoutSidebar === 'function') openCheckoutSidebar();
            } else {
                if (typeof showToast === 'function') {
                    showToast((data.message || 'Promo code saved!') + ' (' + code + ' saved for checkout)', 'info');
                }
            }
        })
        .catch(() => {})
        .finally(() => { if (btn) btn.disabled = false; });
    };

    // Live Countdown Timers
    function updateCountdowns() {
        const nowMs = Date.now();
        document.querySelectorAll('[data-offer-countdown]').forEach(bar => {
            const endMs = Number(bar.dataset.offerCountdown || 0);
            const clock = bar.querySelector('.offer-countdown-clock');
            if (!clock || !endMs) return;
            const diff = Math.max(0, endMs - nowMs);
            if (diff <= 0) {
                clock.textContent = UI.expired;
                return;
            }
            const totalSec = Math.floor(diff / 1000);
            const d = Math.floor(totalSec / 86400);
            const h = Math.floor((totalSec % 86400) / 3600);
            const m = Math.floor((totalSec % 3600) / 60);
            const s = totalSec % 60;
            const pad = n => String(n).padStart(2, '0');
            clock.textContent = (d > 0 ? `${d}d : ` : '') + `${pad(h)}h : ${pad(m)}m : ${pad(s)}s`;
        });
    }
    updateCountdowns();
    setInterval(updateCountdowns, 1000);

    // Close picker modal on backdrop click or Escape
    const pickerModal = document.getElementById('offerSlotPickerModal');
    pickerModal?.addEventListener('click', function(e) {
        if (e.target === pickerModal) closeOfferSlotPicker();
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && pickerModal?.classList.contains('is-open')) {
            closeOfferSlotPicker();
        }
    });
})();
</script>
@endpush
@endsection
